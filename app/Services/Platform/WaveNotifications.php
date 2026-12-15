<?php

namespace App\Services\Platform;

use App\Enums\Role;
use App\Models\PlatformInvoice;
use App\Models\PlatformSetting;
use App\Models\PlatformWaveNotification;
use App\Models\PlatformWavePayment;
use App\Models\User;
use App\Notifications\WavePaymentAutoValidated;
use App\Services\Payments\GatewayDevice;
use App\Services\Payments\GatewayHealth;
use App\Services\Payments\PaymentTextReader;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Validation automatique des paiements Wave : le téléphone du compte marchand (application Passerelle Wave) transmet
 * chaque notification de Wave Business (« Mahamadou Adamu (0709980885) a payé 200F le… »). Un paiement annoncé du
 * même numéro et du même montant est validé seul ; dans le doute (aucun, ou plusieurs factures), rien n'est validé et
 * le validateur décide comme avant. Le téléphone s'identifie par un jeton créé dans la console (haché en base).
 */
class WaveNotifications
{
    /** Un paiement annoncé attend la notification pendant 48 heures (comme le lien du validateur) */
    private const WINDOW_HOURS = 48;

    /** Fuseau des heures écrites par Wave dans ses notifications (compte marchand ivoirien) */
    private const WAVE_TIMEZONE = 'Africa/Abidjan';

    public function __construct(private readonly WavePayments $payments, private readonly PaymentTextReader $reader) {}

    /**
     * Nouveau jeton du téléphone (l'ancien ne marche plus) : montré une seule fois.
     */
    public function rotateToken(): string
    {
        $token = Str::random(48);
        PlatformSetting::put('wave.gateway_token', hash('sha256', $token));
        PlatformSetting::put('wave.gateway_seen_at', null);
        app(GatewayHealth::class)->forget(null);
        app(GatewayDevice::class)->forget(null);

        return $token;
    }

    public function revokeToken(): void
    {
        PlatformSetting::put('wave.gateway_token', null);
        PlatformSetting::put('wave.gateway_seen_at', null);
        app(GatewayHealth::class)->forget(null);
        app(GatewayDevice::class)->forget(null);
    }

    public function checkToken(?string $token): bool
    {
        $hash = PlatformSetting::get('wave.gateway_token');

        return filled($hash) && filled($token) && hash_equals($hash, hash('sha256', (string) $token));
    }

    /**
     * Le téléphone a parlé au serveur (notification ou essai).
     */
    public function seen(): void
    {
        PlatformSetting::put('wave.gateway_seen_at', now()->toIso8601String());
    }

    /**
     * État pour la console (le jeton n'est jamais renvoyé).
     *
     * @return array{linked: bool, seen_at: ?string, endpoint: string, health: array<string, mixed>}
     */
    public function state(): array
    {
        return [
            'linked' => filled(PlatformSetting::get('wave.gateway_token')),
            'seen_at' => PlatformSetting::get('wave.gateway_seen_at'),
            'endpoint' => self::endpoint(),
            // Signe de vie du téléphone : batterie, branchement, problèmes en cours
            'health' => app(GatewayHealth::class)->state(null),
            // Application Passerelle à télécharger (null : pas encore déposée sur ce serveur)
            'app' => CourierApk::gatewayLink(),
        ];
    }

    public static function endpoint(): string
    {
        return WavePayments::consoleUrl('/api/webhooks/wave-notifications');
    }

    /**
     * Notification reçue du téléphone : enregistrée une seule fois, puis rapprochée d'un paiement annoncé.
     *
     * @param  array{title?: ?string, text: string, posted_at?: ?string, key?: ?string}  $data
     */
    public function receive(array $data): PlatformWaveNotification
    {
        $text = Str::limit(trim(($data['text'])), 497);
        // Android reposte une notification mise à jour avec une autre heure : la clé et le texte suffisent à la reconnaître
        $fingerprint = hash('sha256', ($data['key'] ?? '').'|'.$text);
        if (($known = PlatformWaveNotification::query()->where('fingerprint', $fingerprint)->first()) !== null) {
            return $known;
        }

        $parsed = self::parse($text);
        // Phrase que les règles ne reconnaissent pas (Wave l'a changée) : lecture de secours par l'IA, jamais validée seule
        $byAi = false;
        if ($parsed === null && ($parsed = $this->reader->read($text, PaymentTextReader::WAVE)) !== null) {
            $byAi = true;
        }
        try {
            $notification = PlatformWaveNotification::create([
                'fingerprint' => $fingerprint,
                'text' => $text,
                'read_by_ai' => $byAi,
                'payer_name' => ($parsed['name'] ?? '') !== '' ? $parsed['name'] : null,
                'payer_phone' => $parsed['phone'] ?? null,
                'amount' => $parsed['amount'] ?? null,
                'posted_at' => self::date($data['posted_at'] ?? null),
                'paid_at' => $parsed['paid_at'] ?? null,
                'outcome' => $parsed === null ? PlatformWaveNotification::IGNORED : PlatformWaveNotification::UNMATCHED,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Deux envois du téléphone au même instant
            return PlatformWaveNotification::query()->where('fingerprint', $fingerprint)->firstOrFail();
        }

        return $parsed === null ? $notification : $this->match($notification, ! $byAi);
    }

    /**
     * « Paiement À DISTANCE reçu: Mahamadou Adamu (0709980885) a payé 200F le 06/12/2026 08h45. »
     *
     * @return array{name: string, phone: string, amount: int, paid_at: ?Carbon}|null null : ce n'est pas un paiement reçu
     */
    public static function parse(string $text): ?array
    {
        // Espaces insécables des montants (« 25 000F »)
        $text = preg_replace('/[\x{00A0}\x{202F}\x{2009}]/u', ' ', $text) ?? $text;
        if (! preg_match('/re[çc]u\s*:\s*(?<name>[^()]{1,120}?)\s*\((?<phone>\+?[\d ]{8,20})\)\s*a\s+pay[ée]\s*(?<amount>\d[\d .]*)\s*F(?:CFA)?\b/iu', $text, $m)) {
            return null;
        }
        $amount = (int) preg_replace('/\D/', '', $m['amount']);
        $phone = PhoneNumber::normalize($m['phone']);

        if ($amount <= 0 || $phone === null) {
            return null;
        }
        // « le 06/12/2026 08h45 » : heure du paiement chez Wave (à la minute)
        $paidAt = null;
        if (preg_match('/\ble\s+(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(?:à\s+)?(\d{1,2})\s*[h:]\s*(\d{2}))?/iu', $text, $d) && checkdate((int) $d[2], (int) $d[1], (int) $d[3])
            && (int) ($d[4] ?? 0) < 24 && (int) ($d[5] ?? 0) < 60) {
            $paidAt = Carbon::create((int) $d[3], (int) $d[2], (int) $d[1], (int) ($d[4] ?? 0), (int) ($d[5] ?? 0), 0, self::WAVE_TIMEZONE)->utc();
        }

        return ['name' => trim($m['name']), 'phone' => $phone, 'amount' => $amount, 'paid_at' => $paidAt];
    }

    /**
     * Rapprochement avec les paiements annoncés ; $auto faux (notification lue par l'IA) : le paiement trouvé n'est
     * pas validé, il est laissé au validateur.
     */
    private function match(PlatformWaveNotification $notification, bool $auto = true): PlatformWaveNotification
    {
        // Annoncés avant le paiement, depuis moins de 48 heures. L'heure écrite par Wave fait foi (à la minute : 2 minutes
        // de marge) ; sans elle, l'heure d'arrivée sur le téléphone (10 minutes de marge pour son horloge)
        $paidAt = $notification->paid_at ?? $notification->posted_at ?? now();
        $margin = $notification->paid_at ? 2 : 10;
        $candidates = PlatformWavePayment::query()
            ->where('status', PlatformWavePayment::PENDING)
            ->where('amount', $notification->amount)
            ->where('created_at', '>=', now()->subHours(self::WINDOW_HOURS))
            ->where('created_at', '<=', $paidAt->copy()->addMinutes($margin))
            ->with('company:id,timezone')->latest('id')->get()
            ->filter(fn (PlatformWavePayment $p) => PhoneNumber::normalize($p->payer_phone) === $notification->payer_phone)
            ->values();

        if ($candidates->isEmpty()) {
            return $notification;
        }
        // La même facture annoncée plusieurs fois : c'est un seul paiement. Deux factures, ou lecture par l'IA : au
        // validateur de choisir
        if (! $auto || $candidates->pluck('platform_invoice_id')->unique()->count() > 1) {
            $notification->update(['outcome' => PlatformWaveNotification::AMBIGUOUS]);

            return $notification;
        }

        /** @var PlatformWavePayment $payment */
        $payment = $candidates->first();
        $payment = $this->payments->decide($payment, true, null, 'Lien marchand Wave, validé par la notification de Wave Business',
            $notification->paid_at?->copy()->setTimezone($payment->company?->timezone ?? self::WAVE_TIMEZONE)->toDateString());
        if ($payment->status !== PlatformWavePayment::RECEIVED) {
            return $notification;
        }
        $notification->update(['outcome' => PlatformWaveNotification::MATCHED, 'platform_wave_payment_id' => $payment->id]);

        // Les autres annonces de cette facture n'attendent plus rien
        if ($payment->invoice()->value('status') !== PlatformInvoice::OPEN) {
            PlatformWavePayment::query()->whereKey($candidates->skip(1)->modelKeys())->where('status', PlatformWavePayment::PENDING)
                ->update(['status' => PlatformWavePayment::MISSING, 'decided_at' => now()]);
        }
        $this->tellConsole($payment);

        return $notification;
    }

    /**
     * Cloche de la console : le paiement a été validé sans personne.
     */
    private function tellConsole(PlatformWavePayment $payment): void
    {
        try {
            $payment->loadMissing(['invoice', 'company']);
            $admins = User::query()->whereNull('company_id')->where('status', 'active')->role([Role::SuperAdmin->value, Role::PlatformAccountant->value])->get();
            Notification::send($admins, new WavePaymentAutoValidated($payment));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Dernières notifications reçues, pour la console.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function recent(int $limit = 20): Collection
    {
        return PlatformWaveNotification::query()->with(['payment.invoice:id,number', 'payment.company:id,name'])->latest('id')->limit($limit)->get()
            ->map(fn (PlatformWaveNotification $n) => [
                'id' => $n->id, 'outcome' => $n->outcome, 'read_by_ai' => $n->read_by_ai, 'text' => $n->text, 'payer_name' => $n->payer_name,
                'payer_phone' => $n->payer_phone ? PhoneNumber::display($n->payer_phone) : null, 'amount' => $n->amount,
                'received_at' => $n->created_at->toIso8601String(),
                'paid_at' => $n->paid_at?->toIso8601String(),
                'invoice' => $n->payment?->invoice ? ['id' => $n->payment->invoice->id, 'number' => $n->payment->invoice->number] : null,
                'company' => $n->payment?->company?->name,
            ])->values();
    }

    private static function date(?string $value): ?Carbon
    {
        try {
            return filled($value) ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}

<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Jobs\AlertDoorPayment;
use App\Models\Company;
use App\Models\DoorPayment;
use App\Models\DoorWaveNotification;
use App\Models\Order;
use App\Models\User;
use App\Notifications\DoorPaymentToCheck;
use App\Services\Platform\CourierApk;
use App\Services\Platform\WaveNotifications;
use App\Services\Platform\WavePayments;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orange Money : le livreur montre le numéro Orange Money de l'agence et le montant à envoyer ; le SMS « Transfert de …
 * recu de … » reçu sur le téléphone de l'agence confirme le paiement de la même façon (voir OrangeMoneyNotifications).
 *
 * Paiement Wave à la porte (module « Paiement Wave à la porte ») : le livreur affiche le QR code du lien marchand
 * Wave de l'agence avec le montant de la course ; le client paie après avoir vu son colis ; le téléphone de l'agence
 * (application Passerelle Wave, reliée par un code) transmet la notification de Wave Business, qui confirme le
 * paiement sans personne. L'encaissement de la course est alors validé d'office à la caisse. Sans notification
 * (réseau, téléphone éteint), le livreur encaisse comme avant.
 *
 * « Le client a payé mais rien ne s'affiche » : le livreur le déclare, la caisse et les administrateurs de l'agence
 * sont alertés (cloche, e-mail, téléphone des paiements qui sonne) puis relancés (REMINDERS) jusqu'à leur réponse :
 * reçu (l'écran du livreur passe au vert, comme avec la confirmation automatique) ou non reçu.
 */
class DoorPayments
{
    /** Un paiement demandé attend sa notification pendant 45 minutes */
    private const WINDOW_MINUTES = 45;

    /** Paiement déclaré payé : délai laissé à la confirmation automatique avant d'alerter l'agence (secondes) */
    public const CLAIM_WAIT = 60;

    /** Relances de l'agence : minutes écoulées depuis la déclaration du livreur */
    public const REMINDERS = [3, 5, 10, 15, 20, 30, 40];

    public function enabled(?Company $company): bool
    {
        return $this->methods($company) !== [];
    }

    /**
     * Moyens proposés à la porte : Wave (lien marchand réglé), Orange Money (numéro réglé).
     *
     * @return list<string>
     */
    public function methods(?Company $company): array
    {
        if ($company === null) {
            return [];
        }

        return array_values(array_filter([
            filled($company->wave_door_link) && $company->hasFeature(PlatformFeature::DoorWave) ? DoorPayment::WAVE : null,
            filled($company->orange_door_number) && $company->hasFeature(PlatformFeature::DoorOrange) ? DoorPayment::ORANGE_MONEY : null,
        ]));
    }

    /** Frais ajoutés au montant demandé au client (Orange Money : retrait à sa charge, si l'agence le veut) */
    public function feeFor(Company $company, string $method, int $amount): int
    {
        return $method === DoorPayment::ORANGE_MONEY ? (int) ceil($amount * (float) $company->orange_door_fee_percent / 100) : 0;
    }

    // ───────────── Téléphone de l'agence ─────────────

    /** Nouveau code de liaison (l'ancien ne marche plus) : montré une seule fois */
    public function linkGateway(Company $company): string
    {
        $token = 'ag'.$company->id.'_'.Str::random(48);
        $company->forceFill(['wave_gateway_token' => hash('sha256', $token), 'wave_gateway_seen_at' => null, 'wave_gateway_health' => null])->save();
        app(GatewayDevice::class)->forget($company);

        return WavePayments::consoleUrl('/api/webhooks/wave-notifications').'#'.$token;
    }

    public function unlinkGateway(Company $company): void
    {
        $company->forceFill(['wave_gateway_token' => null, 'wave_gateway_seen_at' => null, 'wave_gateway_health' => null])->save();
        app(GatewayDevice::class)->forget($company);
    }

    public function companyForToken(?string $token): ?Company
    {
        return filled($token) ? Company::query()->where('wave_gateway_token', hash('sha256', (string) $token))->first() : null;
    }

    public function seen(Company $company): void
    {
        $company->forceFill(['wave_gateway_seen_at' => now()])->save();
    }

    /**
     * @return array{linked: bool, seen_at: ?string, health: array<string, mixed>}
     */
    public function gateway(Company $company): array
    {
        return ['linked' => filled($company->wave_gateway_token), 'seen_at' => $company->wave_gateway_seen_at?->toIso8601String(), 'health' => app(GatewayHealth::class)->state($company), 'app' => CourierApk::gatewayLink()];
    }

    // ───────────── À la porte ─────────────

    /**
     * Le livreur demande le paiement : un seul paiement en attente par course, au montant à encaisser.
     */
    public function start(User $user, Order $order, ?string $method = null): DoorPayment
    {
        $order->loadMissing('company');
        $methods = $this->methods($order->company);
        $method ??= $methods[0] ?? DoorPayment::WAVE;
        if (! in_array($method, $methods, true)) {
            throw new BusinessRuleException('Ce paiement à la porte n\'est pas activé pour votre agence.');
        }
        if (! in_array($order->status, [OrderStatus::DeliveryAssigned, OrderStatus::OutForDelivery], true) || $order->cod_amount <= 0) {
            throw new BusinessRuleException('Cette course n\'a rien à encaisser pour le moment.');
        }
        if (($received = $this->latest($order))?->status === DoorPayment::RECEIVED && $received->amount === (int) $order->cod_amount) {
            return $received;
        }
        // Même demande déjà en attente : on la garde (le client est peut-être en train de payer)
        $fee = $this->feeFor($order->company, $method, (int) $order->cod_amount);
        if ($received?->status === DoorPayment::PENDING && $received->method === $method && $received->amount === (int) $order->cod_amount
            && $received->fee === $fee && $received->created_at->gt(now()->subMinutes(self::WINDOW_MINUTES - 15))) {
            return $received;
        }

        DoorPayment::withoutGlobalScopes()->where('order_id', $order->id)->where('status', DoorPayment::PENDING)->update(['status' => DoorPayment::CANCELLED]);

        return DoorPayment::create([
            'company_id' => $order->company_id, 'order_id' => $order->id, 'user_id' => $user->id,
            'amount' => (int) $order->cod_amount, 'status' => DoorPayment::PENDING, 'method' => $method, 'fee' => $fee,
        ]);
    }

    public function latest(Order $order): ?DoorPayment
    {
        return DoorPayment::withoutGlobalScopes()->where('order_id', $order->id)->where('status', '!=', DoorPayment::CANCELLED)->latest('id')->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(DoorPayment $payment, Company $company): array
    {
        return [
            'id' => $payment->id,
            'status' => $payment->status,
            'amount' => $payment->amount,
            'method' => $payment->method,
            'reference' => $payment->reference(),
            // Wave : à afficher en QR code, le lien marchand de l'agence avec le montant
            'link' => $payment->method === DoorPayment::WAVE ? $this->linkFor($company, $payment->amount) : null,
            // Orange Money : le numéro de l'agence et le montant à envoyer (frais compris)
            'number' => $payment->method === DoorPayment::ORANGE_MONEY ? PhoneNumber::display($company->orange_door_number) : null,
            'fee' => $payment->fee,
            'amount_to_send' => $payment->amount + $payment->fee,
            'provider_ref' => $payment->provider_ref,
            'payer_name' => $payment->payer_name,
            'payer_phone' => $payment->payer_phone ? PhoneNumber::display($payment->payer_phone) : null,
            'paid_at' => $payment->paid_at,
            // Déclaré payé par le livreur : l'agence vérifie et répond
            'claimed_at' => $payment->claimed_at,
            // Téléphone de l'agence relié : la confirmation arrive seule ; sinon le livreur saisit la référence
            'automatic' => filled($company->wave_gateway_token),
        ];
    }

    public function linkFor(Company $company, int $amount): string
    {
        $link = (string) $company->wave_door_link;

        return str_contains($link, '{montant}')
            ? str_replace('{montant}', (string) $amount, $link)
            : $link.(str_contains($link, '?') ? '&' : '?').'amount='.$amount;
    }

    /**
     * L'encaissement annoncé par le livreur est-il prouvé par un paiement confirmé de cette course ?
     */
    public function proves(Order $order, ?string $reference, int $collected): bool
    {
        $payment = $this->latest($order);

        return $payment !== null && $payment->status === DoorPayment::RECEIVED && $payment->reference() === trim((string) $reference)
            && $payment->amount === $collected;
    }

    // ───────────── « Le client a payé mais rien ne s'affiche » ─────────────

    /**
     * Le livreur déclare le paiement fait : l'agence est alertée, tout de suite sans téléphone relié, sinon une minute
     * plus tard si la confirmation n'est toujours pas arrivée.
     */
    public function claim(DoorPayment $payment): DoorPayment
    {
        if ($payment->status !== DoorPayment::PENDING || $payment->claimed_at !== null) {
            return $payment;
        }
        $payment->update(['claimed_at' => now()]);
        if (filled(Company::query()->whereKey($payment->company_id)->value('wave_gateway_token'))) {
            AlertDoorPayment::dispatch($payment->id)->delay(now()->addSeconds(self::CLAIM_WAIT));
        } else {
            $this->alert($payment);
        }

        return $payment->fresh();
    }

    /** Première alerte, une seule fois, si le paiement attend toujours */
    public function alertIfStillPending(int $paymentId): void
    {
        $payment = DoorPayment::withoutGlobalScopes()->find($paymentId);
        if ($payment !== null && $this->waiting($payment) && ($payment->alerts ?? []) === []) {
            $this->alert($payment);
        }
    }

    /**
     * Relances des paiements déclarés payés et toujours sans réponse (planificateur, chaque minute) : seule la
     * dernière relance due part. Renvoie le nombre de messages partis.
     */
    public function remindDue(): int
    {
        $sent = 0;
        DoorPayment::withoutGlobalScopes()->where('status', DoorPayment::PENDING)->whereNotNull('claimed_at')
            ->where('claimed_at', '>=', now()->subMinutes(max(self::REMINDERS) + 5))->with('order:id,status')->get()
            ->filter(fn (DoorPayment $payment) => $this->waiting($payment))
            ->each(function (DoorPayment $payment) use (&$sent) {
                $alerts = collect($payment->alerts ?? []);
                if ($alerts->isEmpty()) {
                    // Première alerte : la tâche différée s'en charge ; rattrapage si elle s'est perdue
                    if ($payment->claimed_at->lte(now()->subSeconds(self::CLAIM_WAIT * 2))) {
                        $this->alert($payment);
                        $sent++;
                    }

                    return;
                }
                $due = collect(self::REMINDERS)->filter(fn (int $minutes) => $payment->claimed_at->lte(now()->subMinutes($minutes)))->count();
                if ($due > (int) $alerts->max(fn (array $a) => $a['reminder'] ?? 0)) {
                    $this->alert($payment, $due);
                    $sent++;
                }
            });

        return $sent;
    }

    /**
     * Réponse de l'agence (caisse, administrateur, ou depuis le téléphone des paiements : $actor null) : reçu, le
     * paiement est confirmé comme par la notification ; non reçu, le livreur encaisse autrement.
     */
    public function decide(DoorPayment $payment, bool $received, ?User $actor): DoorPayment
    {
        if ($payment->status !== DoorPayment::PENDING) {
            return $payment;
        }
        $payment->update([
            'status' => $received ? DoorPayment::RECEIVED : DoorPayment::MISSING,
            'paid_at' => $received ? now() : null,
            'decided_by' => $actor?->id, 'decided_at' => now(),
        ]);

        return $payment->fresh();
    }

    /**
     * Paiements déclarés payés qui attendent la réponse de l'agence, les plus anciens d'abord.
     *
     * @return Collection<int, DoorPayment>
     */
    public function toCheck(Company $company): Collection
    {
        return DoorPayment::withoutGlobalScopes()->where('company_id', $company->id)->where('status', DoorPayment::PENDING)
            ->whereNotNull('claimed_at')->where('claimed_at', '>=', now()->subMinutes(max(self::REMINDERS) + 5))
            ->with(['order:id,status,tracking_code,recipient_name,recipient_phone', 'user:id,name'])->oldest('claimed_at')->get()
            ->filter(fn (DoorPayment $payment) => $this->waiting($payment))->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentToCheck(DoorPayment $payment): array
    {
        return [
            'id' => $payment->id, 'method' => $payment->method, 'amount' => $payment->amount, 'fee' => $payment->fee,
            'amount_to_receive' => $payment->amount + $payment->fee,
            'claimed_at' => $payment->claimed_at?->toIso8601String(),
            'courier' => $payment->user?->name,
            'order' => ['id' => $payment->order_id, 'tracking_code' => $payment->order?->tracking_code, 'recipient_name' => $payment->order?->recipient_name,
                'recipient_phone' => $payment->order?->recipient_phone ? PhoneNumber::display($payment->order->recipient_phone) : null],
            'alerts' => count($payment->alerts ?? []),
        ];
    }

    /**
     * Ce qui fait sonner le téléphone des paiements de l'agence : les paiements dont l'alerte est partie.
     *
     * @return list<array{id: string, title: string, amount: string, line: string, since: ?string}>
     */
    public function alarms(Company $company): array
    {
        return $this->toCheck($company)->filter(fn (DoorPayment $payment) => ($payment->alerts ?? []) !== [])
            ->map(fn (DoorPayment $payment) => [
                'id' => 'd'.$payment->id,
                'title' => 'Paiement '.DoorPaymentToCheck::means($payment).' à vérifier',
                'amount' => Money::format($payment->amount + $payment->fee),
                'line' => trim(($payment->user?->name ?? 'Livreur').' · course '.($payment->order?->tracking_code ?? '').' · '.($payment->order?->recipient_name ?? ''), ' ·'),
                'since' => $payment->claimed_at?->toIso8601String(),
            ])->values()->all();
    }

    /** Le livreur attend encore la réponse : paiement en attente, déclaré payé, course toujours en livraison */
    private function waiting(DoorPayment $payment): bool
    {
        return $payment->status === DoorPayment::PENDING && $payment->claimed_at !== null
            && in_array($payment->order?->status, [OrderStatus::DeliveryAssigned, OrderStatus::OutForDelivery], true);
    }

    /** Cloche et e-mail de la caisse et des administrateurs ($reminder : numéro de la relance, 0 pour la première alerte) */
    private function alert(DoorPayment $payment, int $reminder = 0): void
    {
        $payment->update(['alerts' => [...($payment->alerts ?? []), ['at' => now()->toIso8601String(), 'reminder' => $reminder]]]);
        try {
            $payment->loadMissing(['order', 'user']);
            $company = Company::query()->find($payment->company_id);
            $staff = User::query()->where('company_id', $payment->company_id)->where('status', UserStatus::Active->value)
                ->whereHas('roles', fn ($q) => $q->whereIn('name', [Role::Admin->value, Role::Cashier->value]))->get();
            Notification::send($staff, new DoorPaymentToCheck($payment, $reminder, $company?->url('/admin/paiements-porte')));
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ───────────── Notification de Wave Business ─────────────

    /**
     * Notification transmise par le téléphone de l'agence : enregistrée une seule fois, puis rapprochée d'un paiement
     * demandé du même montant. Renvoie ce qu'elle a donné.
     *
     * @param  array{title?: ?string, text: string, posted_at?: ?string, key?: ?string}  $data
     */
    public function receive(Company $company, array $data): string
    {
        $text = Str::limit(trim($data['text']), 497);
        // Orange Money : SMS d'Orange seulement (nom d'expéditeur), reconnu par sa référence, unique
        $orange = OrangeMoneyNotifications::fromOrange($data['title'] ?? null) ? OrangeMoneyNotifications::parse($text) : null;
        $fingerprint = hash('sha256', $orange ? 'om|'.$orange['ref'] : ($data['key'] ?? '').'|'.$text);
        $known = DoorWaveNotification::withoutGlobalScopes()->where('company_id', $company->id)->where('fingerprint', $fingerprint)->first();
        if ($known !== null) {
            return $known->outcome;
        }

        $parsed = $orange ?? WaveNotifications::parse($text);
        $method = $orange ? DoorPayment::ORANGE_MONEY : DoorPayment::WAVE;
        // Phrase que les règles ne reconnaissent pas (Wave ou Orange l'ont changée) : lecture de secours par l'IA,
        // jamais validée seule
        $byAi = false;
        if ($parsed === null) {
            $fromOrange = OrangeMoneyNotifications::fromOrange($data['title'] ?? null);
            $parsed = app(PaymentTextReader::class)->read($text, $fromOrange ? PaymentTextReader::ORANGE : PaymentTextReader::WAVE);
            $byAi = $parsed !== null;
            $method = $fromOrange ? DoorPayment::ORANGE_MONEY : DoorPayment::WAVE;
        }
        try {
            $notification = DoorWaveNotification::create([
                'company_id' => $company->id, 'fingerprint' => $fingerprint, 'text' => $text,
                'payer_name' => ($parsed['name'] ?? '') !== '' ? $parsed['name'] : null, 'payer_phone' => $parsed['phone'] ?? null,
                'amount' => $parsed['amount'] ?? null, 'paid_at' => $parsed['paid_at'] ?? null,
                'outcome' => $parsed === null ? 'ignored' : 'unmatched',
                'method' => $method, 'provider_ref' => $orange['ref'] ?? $parsed['ref'] ?? null, 'read_by_ai' => $byAi,
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'unmatched';
        }
        if ($parsed === null) {
            return 'ignored';
        }

        // Demandés avant le paiement, depuis moins de 45 minutes, au même montant (frais compris), par le même moyen
        $paidAt = $parsed['paid_at'] ?? now();
        // Orange Money : un SMS ancien (rejoué, recopié) ne confirme rien
        if ($method === DoorPayment::ORANGE_MONEY && $paidAt->lt(now()->subMinutes(self::WINDOW_MINUTES))) {
            return 'unmatched';
        }
        $candidates = DoorPayment::withoutGlobalScopes()->where('company_id', $company->id)
            ->where('status', DoorPayment::PENDING)->where('method', $method)->whereRaw('amount + fee = ?', [$parsed['amount']])
            ->where('created_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))
            ->where('created_at', '<=', $paidAt->copy()->addMinutes(2))
            ->with('order:id,recipient_phone,recipient_phone2')->get();

        // Lu par l'IA : rien n'est validé seul, l'agence décide (la course attend toujours sa réponse)
        if ($byAi) {
            if ($candidates->isEmpty()) {
                return 'unmatched';
            }
            $notification->update(['outcome' => 'ambiguous']);

            return 'ambiguous';
        }
        // Deux courses au même montant en même temps : celle dont le client a payé avec son numéro ; sinon personne
        if ($candidates->count() > 1) {
            $candidates = $candidates->filter(fn (DoorPayment $p) => in_array($parsed['phone'], [
                PhoneNumber::normalize($p->order?->recipient_phone), PhoneNumber::normalize($p->order?->recipient_phone2),
            ], true))->values();
            if ($candidates->count() !== 1) {
                $notification->update(['outcome' => 'ambiguous']);

                return 'ambiguous';
            }
        }
        if ($candidates->isEmpty()) {
            return 'unmatched';
        }

        /** @var DoorPayment $payment */
        $payment = $candidates->first();
        $payment->update(['status' => DoorPayment::RECEIVED, 'payer_name' => $parsed['name'], 'payer_phone' => $parsed['phone'], 'paid_at' => $paidAt, 'provider_ref' => $orange['ref'] ?? null]);
        $notification->update(['outcome' => 'matched', 'door_payment_id' => $payment->id]);

        return 'matched';
    }

    /** Phrase pour la fiche de la course */
    public function summary(DoorPayment $payment): string
    {
        return ($payment->method === DoorPayment::ORANGE_MONEY
            ? 'Paiement Orange Money de '.Money::format($payment->amount + $payment->fee).' confirmé par le SMS d\'Orange Money'.($payment->provider_ref ? " (réf. {$payment->provider_ref})" : '')
            : 'Paiement Wave de '.Money::format($payment->amount).' confirmé par Wave Business')
            .($payment->payer_name ? ' ('.$payment->payer_name.($payment->payer_phone ? ', '.PhoneNumber::display($payment->payer_phone) : '').')' : '');
    }
}

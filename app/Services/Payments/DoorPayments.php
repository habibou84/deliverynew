<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\DoorPayment;
use App\Models\DoorWaveNotification;
use App\Models\Order;
use App\Models\User;
use App\Services\Platform\WaveNotifications;
use App\Services\Platform\WavePayments;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Orange Money : le livreur montre le numéro Orange Money de l'agence et le montant à envoyer ; le SMS « Transfert de …
 * recu de … » reçu sur le téléphone de l'agence confirme le paiement de la même façon (voir OrangeMoneyNotifications).
 *
 * Paiement Wave à la porte (module « Paiement Wave à la porte ») : le livreur affiche le QR code du lien marchand
 * Wave de l'agence avec le montant de la course ; le client paie après avoir vu son colis ; le téléphone de l'agence
 * (application Passerelle Wave, reliée par un code) transmet la notification de Wave Business, qui confirme le
 * paiement sans personne. L'encaissement de la course est alors validé d'office à la caisse. Sans notification
 * (réseau, téléphone éteint), le livreur encaisse comme avant.
 */
class DoorPayments
{
    /** Un paiement demandé attend sa notification pendant 45 minutes */
    private const WINDOW_MINUTES = 45;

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

        return WavePayments::consoleUrl('/api/webhooks/wave-notifications').'#'.$token;
    }

    public function unlinkGateway(Company $company): void
    {
        $company->forceFill(['wave_gateway_token' => null, 'wave_gateway_seen_at' => null, 'wave_gateway_health' => null])->save();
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
        return ['linked' => filled($company->wave_gateway_token), 'seen_at' => $company->wave_gateway_seen_at?->toIso8601String(), 'health' => app(GatewayHealth::class)->state($company)];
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
        try {
            $notification = DoorWaveNotification::create([
                'company_id' => $company->id, 'fingerprint' => $fingerprint, 'text' => $text,
                'payer_name' => $parsed['name'] ?? null, 'payer_phone' => $parsed['phone'] ?? null,
                'amount' => $parsed['amount'] ?? null, 'paid_at' => $parsed['paid_at'] ?? null,
                'outcome' => $parsed === null ? 'ignored' : 'unmatched',
                'method' => $method, 'provider_ref' => $orange['ref'] ?? null,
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
        if ($orange && $paidAt->lt(now()->subMinutes(self::WINDOW_MINUTES))) {
            return 'unmatched';
        }
        $candidates = DoorPayment::withoutGlobalScopes()->where('company_id', $company->id)
            ->where('status', DoorPayment::PENDING)->where('method', $method)->whereRaw('amount + fee = ?', [$parsed['amount']])
            ->where('created_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))
            ->where('created_at', '<=', $paidAt->copy()->addMinutes(2))
            ->with('order:id,recipient_phone,recipient_phone2')->get();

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

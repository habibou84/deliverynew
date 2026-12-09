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
        return $company !== null && filled($company->wave_door_link) && $company->hasFeature(PlatformFeature::DoorPayment);
    }

    // ───────────── Téléphone de l'agence ─────────────

    /** Nouveau code de liaison (l'ancien ne marche plus) : montré une seule fois */
    public function linkGateway(Company $company): string
    {
        $token = 'ag'.$company->id.'_'.Str::random(48);
        $company->forceFill(['wave_gateway_token' => hash('sha256', $token), 'wave_gateway_seen_at' => null])->save();

        return WavePayments::consoleUrl('/api/webhooks/wave-notifications').'#'.$token;
    }

    public function unlinkGateway(Company $company): void
    {
        $company->forceFill(['wave_gateway_token' => null, 'wave_gateway_seen_at' => null])->save();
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
     * @return array{linked: bool, seen_at: ?string}
     */
    public function gateway(Company $company): array
    {
        return ['linked' => filled($company->wave_gateway_token), 'seen_at' => $company->wave_gateway_seen_at?->toIso8601String()];
    }

    // ───────────── À la porte ─────────────

    /**
     * Le livreur demande le paiement : un seul paiement en attente par course, au montant à encaisser.
     */
    public function start(User $user, Order $order): DoorPayment
    {
        $order->loadMissing('company');
        if (! $this->enabled($order->company)) {
            throw new BusinessRuleException('Le paiement Wave à la porte n\'est pas activé pour votre agence.');
        }
        if (! in_array($order->status, [OrderStatus::DeliveryAssigned, OrderStatus::OutForDelivery], true) || $order->cod_amount <= 0) {
            throw new BusinessRuleException('Cette course n\'a rien à encaisser pour le moment.');
        }
        if (($received = $this->latest($order))?->status === DoorPayment::RECEIVED && $received->amount === (int) $order->cod_amount) {
            return $received;
        }

        DoorPayment::withoutGlobalScopes()->where('order_id', $order->id)->where('status', DoorPayment::PENDING)->update(['status' => DoorPayment::CANCELLED]);

        return DoorPayment::create([
            'company_id' => $order->company_id, 'order_id' => $order->id, 'user_id' => $user->id,
            'amount' => (int) $order->cod_amount, 'status' => DoorPayment::PENDING,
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
            'reference' => $payment->reference(),
            // À afficher en QR code : le lien marchand de l'agence avec le montant
            'link' => $this->linkFor($company, $payment->amount),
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
        $fingerprint = hash('sha256', ($data['key'] ?? '').'|'.$text);
        $known = DoorWaveNotification::withoutGlobalScopes()->where('company_id', $company->id)->where('fingerprint', $fingerprint)->first();
        if ($known !== null) {
            return $known->outcome;
        }

        $parsed = WaveNotifications::parse($text);
        try {
            $notification = DoorWaveNotification::create([
                'company_id' => $company->id, 'fingerprint' => $fingerprint, 'text' => $text,
                'payer_name' => $parsed['name'] ?? null, 'payer_phone' => $parsed['phone'] ?? null,
                'amount' => $parsed['amount'] ?? null, 'paid_at' => $parsed['paid_at'] ?? null,
                'outcome' => $parsed === null ? 'ignored' : 'unmatched',
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'unmatched';
        }
        if ($parsed === null) {
            return 'ignored';
        }

        // Demandés avant le paiement, depuis moins de 45 minutes, au même montant
        $paidAt = $parsed['paid_at'] ?? now();
        $candidates = DoorPayment::withoutGlobalScopes()->where('company_id', $company->id)
            ->where('status', DoorPayment::PENDING)->where('amount', $parsed['amount'])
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
        $payment->update(['status' => DoorPayment::RECEIVED, 'payer_name' => $parsed['name'], 'payer_phone' => $parsed['phone'], 'paid_at' => $paidAt]);
        $notification->update(['outcome' => 'matched', 'door_payment_id' => $payment->id]);

        return 'matched';
    }

    /** Phrase pour la fiche de la course */
    public function summary(DoorPayment $payment): string
    {
        return 'Paiement Wave de '.Money::format($payment->amount).' confirmé par Wave Business'
            .($payment->payer_name ? ' ('.$payment->payer_name.($payment->payer_phone ? ', '.PhoneNumber::display($payment->payer_phone) : '').')' : '');
    }
}

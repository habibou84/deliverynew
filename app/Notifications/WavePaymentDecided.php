<?php

namespace App\Notifications;

use App\Models\PlatformWavePayment;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Paiement Wave d'une facture confirmé, ou pas retrouvé : cloche et temps réel des administrateurs de l'entreprise
 * (ils n'ont pas à rester sur la page de paiement).
 */
class WavePaymentDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PlatformWavePayment $payment) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $amount = Money::format($this->payment->amount);
        $number = $this->payment->invoice?->number;
        [$title, $body] = $this->payment->status === PlatformWavePayment::RECEIVED
            ? ["Paiement confirmé : {$amount}", "Votre paiement Wave de la facture {$number} est enregistré."]
            : ["Paiement Wave non retrouvé : {$amount}", "Facture {$number} : vérifiez dans Wave, puis réessayez dans « Mon abonnement » ou contactez-nous."];

        return [
            'kind' => 'platform_billing',
            'title' => $title,
            'body' => $body,
            'invoice_id' => $this->payment->platform_invoice_id,
            'href' => '/admin/abonnement',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

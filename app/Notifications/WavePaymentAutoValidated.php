<?php

namespace App\Notifications;

use App\Models\PlatformWavePayment;
use App\Support\Money;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Cloche de la console : paiement Wave validé seul, par la notification de Wave Business.
 */
class WavePaymentAutoValidated extends Notification
{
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
        return [
            'kind' => 'wave_payment',
            'title' => 'Paiement Wave validé automatiquement : '.Money::format($this->payment->amount),
            'body' => ($this->payment->company?->name ?? 'Entreprise').' · facture '.($this->payment->invoice?->number ?? '').' · depuis le '.$this->payment->payer_phone.'. Wave Business a confirmé la réception.',
            'href' => '/console/factures/'.$this->payment->platform_invoice_id,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

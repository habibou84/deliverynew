<?php

namespace App\Notifications;

use App\Models\DoorPayment;
use App\Support\Money;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Paiement à la porte déclaré payé par le livreur et pas confirmé seul : cloche (son d'alerte) et e-mail de la caisse
 * et des administrateurs de l'agence, relancés tant que personne n'a décidé.
 */
class DoorPaymentToCheck extends Notification
{
    public function __construct(public DoorPayment $payment, public int $reminder = 0, private readonly ?string $url = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['database', 'broadcast', 'mail'] : ['database', 'broadcast'];
    }

    public function title(): string
    {
        return ($this->reminder > 0 ? "⏰ Rappel {$this->reminder} · paiement " : '💳 Paiement ').self::means($this->payment).' à vérifier : '.Money::format($this->payment->amount + $this->payment->fee);
    }

    public function body(): string
    {
        $courier = $this->payment->user?->name ?? 'Le livreur';
        $code = $this->payment->order?->tracking_code;
        $where = $this->payment->method === DoorPayment::ORANGE_MONEY ? 'vos SMS Orange Money' : 'Wave Business';

        return "{$courier} indique que le client a payé".($code ? " la course {$code}" : '').", mais la confirmation n'est pas arrivée. Vérifiez dans {$where}, puis répondez Reçu ou Non reçu : le livreur attend à la porte.";
    }

    public static function means(DoorPayment $payment): string
    {
        return $payment->method === DoorPayment::ORANGE_MONEY ? 'Orange Money' : 'Wave';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'door_payment',
            'title' => $this->title(),
            'body' => $this->body(),
            'severity' => 'alert',
            'door_payment_id' => $this->payment->id,
            'href' => '/admin/paiements-porte',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title())
            ->greeting('Un livreur attend votre réponse.')
            ->line($this->body())
            ->action('Vérifier et répondre', $this->url ?? url('/admin/paiements-porte'));
    }
}

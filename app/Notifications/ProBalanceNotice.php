<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Solde de courses Pro bas ou épuisé (facturation à la course livrée) : cloche et temps réel des administrateurs
 * de l'entreprise.
 */
class ProBalanceNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $stage, public int $credits) {}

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
        [$title, $body] = $this->stage === 'empty'
            ? ['Solde Pro épuisé', 'Le Pro reste en service jusqu\'à ce soir, puis s\'arrête. Vos courses continuent normalement. Rechargez dans « Mon abonnement ».']
            : ["Solde Pro bas : {$this->credits} course(s)", 'Rechargez dans « Mon abonnement » pour garder le Pro.'];

        return [
            'kind' => 'platform_billing',
            'title' => $title,
            'body' => $body,
            'href' => '/admin/abonnement',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Une boutique de Jibiat Marchand demande les tarifs de l'entreprise (contrat socle 1.24) : elle veut travailler
 * avec elle mais ne voit aucun prix depuis son point de départ.
 */
class TariffsRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $store, public string $phone, public ?string $pickup, public ?string $message = null) {}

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
        $from = $this->pickup ? " depuis {$this->pickup}" : '';

        return [
            'kind' => 'tariffs_requested',
            'title' => '💬 '.$this->store.' demande vos tarifs',
            'body' => "Cette boutique de Jibiat Marchand veut livrer avec vous{$from} mais ne voit pas vos prix. Définissez vos tarifs, ou appelez-la : {$this->phone}."
                .($this->message ? " « {$this->message} »" : ''),
            'severity' => 'note',
            'href' => '/admin/livraison',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

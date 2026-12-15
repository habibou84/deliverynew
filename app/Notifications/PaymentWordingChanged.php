<?php

namespace App\Notifications;

use App\Services\Payments\PaymentTextReader;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Cloche de la console : un paiement de Wave ou d'Orange Money n'a été lu que par l'IA (la phrase a changé). Les
 * paiements lus ainsi attendent le validateur ; les règles de lecture sont à mettre à jour.
 */
class PaymentWordingChanged extends Notification
{
    public function __construct(public string $source, public string $text) {}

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
        $name = $this->source === PaymentTextReader::ORANGE ? 'Orange Money' : 'Wave';

        return [
            'kind' => 'wave_payment',
            'title' => "{$name} a changé la phrase de ses paiements",
            'body' => 'Message lu par l\'IA, à valider à la main en attendant la mise à jour de la lecture automatique : « '.Str::limit($this->text, 160).' »',
            'href' => '/console/paiements',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

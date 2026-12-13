<?php

namespace App\Notifications;

use App\Models\PlatformConversation;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Services\Push\WebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Message reçu sur le WhatsApp de Jibiat (messagerie de la console) : notification push à chaque message, sur le
 * téléphone de l'équipe ; cloche et temps réel seulement au premier message non lu de la conversation.
 */
class PlatformMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PlatformConversation $conversation, public string $text, public bool $first = true) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = $this->first ? ['database', 'broadcast'] : [];
        if ($notifiable instanceof User && WebPush::enabled() && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $from = $this->conversation->company?->name ?: ($this->conversation->name ?: $this->conversation->phone);

        return [
            'kind' => 'platform_message',
            'title' => "Message de {$from}",
            'body' => Str::limit($this->text, 140),
            'conversation_id' => $this->conversation->id,
            'href' => '/console/whatsapp?conversation='.$this->conversation->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toWebPush(object $notifiable): array
    {
        $data = $this->toArray($notifiable);

        // Une notification par conversation : le message suivant remplace le précédent et sonne à nouveau
        return ['title' => $data['title'], 'body' => $data['body'], 'url' => $data['href'], 'tag' => 'platform-message-'.$this->conversation->id];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

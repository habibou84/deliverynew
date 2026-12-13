<?php

namespace App\Notifications;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Téléphone des paiements (application Passerelle) muet, débranché ou sans accès aux notifications, puis de retour :
 * e-mail au validateur de la plateforme, cloche de la console ; cloche et e-mail des administrateurs d'une agence.
 */
class GatewayPhoneAlert extends Notification
{
    /**
     * @param  array{who: ?string, problems: list<string>, recovered: bool, href: string, url: string}  $details
     */
    public function __construct(private readonly array $details, private readonly ?string $mailer = null, private readonly ?string $from = null, private readonly bool $mailUsers = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        return $this->mailUsers && filled($notifiable->email ?? null) ? ['database', 'broadcast', 'mail'] : ['database', 'broadcast'];
    }

    /**
     * @param  array{recovered: bool}  $details
     */
    public static function title(array $details): string
    {
        return $details['recovered'] ? 'Téléphone des paiements de nouveau en ligne' : 'Téléphone des paiements à vérifier';
    }

    /**
     * Texte court (WhatsApp).
     *
     * @param  array{who: ?string, problems: list<string>, recovered: bool}  $details
     */
    public static function text(array $details): string
    {
        return 'Jibiat · '.($details['recovered'] ? '✅ ' : '📵 ').self::title($details)."\n".self::body($details);
    }

    /**
     * @param  array{problems: list<string>, recovered: bool}  $details
     */
    private static function body(array $details): string
    {
        return $details['recovered']
            ? 'Les paiements Wave et Orange Money sont de nouveau confirmés automatiquement.'
            : implode(' ', $details['problems']).' En attendant, les paiements ne sont plus confirmés automatiquement.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'gateway_phone',
            'title' => ($this->details['recovered'] ? '✅ ' : '📵 ').self::title($this->details),
            'body' => self::body($this->details),
            'severity' => $this->details['recovered'] ? 'info' : 'alert',
            'href' => $this->details['href'],
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = new MailMessage;
        if ($this->mailer !== null) {
            $message->mailer($this->mailer);
        }
        if ($this->from !== null) {
            $message->from($this->from, 'Jibiat');
        }
        $message->subject(self::title($this->details).' · Jibiat')
            ->greeting(self::title($this->details))
            ->line(self::body($this->details));
        if (! $this->details['recovered']) {
            $message->line('Vérifiez que le téléphone est allumé, branché, connecté à Internet, et que l\'application Passerelle est ouverte.');
        }

        return $message->action('Voir le téléphone relié', $this->details['url']);
    }
}

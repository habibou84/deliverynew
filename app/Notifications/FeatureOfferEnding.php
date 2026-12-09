<?php

namespace App\Notifications;

use App\Enums\PlatformFeature;
use App\Models\FeatureOverride;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Une fonctionnalité offerte à une entreprise se termine bientôt : cloche et temps réel de la console, pour
 * prolonger, vendre ou laisser finir.
 */
class FeatureOfferEnding extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FeatureOverride $override) {}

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
        $label = PlatformFeature::tryFrom($this->override->feature)?->label() ?? $this->override->feature;

        return [
            'kind' => 'feature_offer_ending',
            'title' => "Fin d'une fonctionnalité offerte : {$this->override->company?->name}",
            'body' => "« {$label} » est offerte jusqu'au {$this->override->until?->format('d/m/Y')}. Ensuite, retour à la formule.",
            'company_id' => $this->override->company_id,
            'href' => '/console/entreprises/'.$this->override->company_id.'?onglet=fonctionnalites',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

<?php

namespace App\Notifications;

use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Services\Platform\BillingSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Facture de la plateforme émise ou en retard : cloche et temps réel des administrateurs
 * de l'entreprise.
 */
class PlatformBillingNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PlatformInvoice $invoice, public string $stage) {}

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
        $amount = number_format($this->invoice->balance(), 0, ',', ' ').' F';
        $due = $this->invoice->due_at->format('d/m/Y');
        $days = BillingSettings::get('grace_days');
        // Formule par défaut : sans paiement, l'entreprise y revient (au lieu de voir ses courses bloquées)
        $fallback = Plan::fallback();
        $switchOn = $this->invoice->due_at->copy()->addDays($days)->format('d/m/Y');
        $then = $fallback === null ? null : "Sans paiement, votre entreprise passera à la formule « {$fallback->name} » le {$switchOn}"
            .($fallback->max_couriers !== null ? " ({$fallback->max_couriers} livreur(s) actif(s) : choisissez ceux que vous gardez dans « Mon abonnement »)." : '.');

        [$title, $body] = match ($this->stage) {
            'issued' => ["Facture {$this->invoice->number} : {$amount}", 'Abonnement '.($this->invoice->cycle === 'weekly' ? 'de la semaine' : 'du mois').", à régler avant le {$due}."],
            'due' => ["Facture {$this->invoice->number} à régler aujourd'hui", "{$amount} à payer. ".($then ?? "Sans paiement, la création de courses sera suspendue {$days} jours après l'échéance.")],
            'warning' => ["Facture {$this->invoice->number} en retard", "{$amount} à payer depuis le {$due}. ".($then ?? 'La création de courses sera bientôt suspendue.')],
            'downgraded' => ['Formule « '.($fallback->name ?? 'par défaut').' » en place', "Facture {$this->invoice->number} impayée : votre entreprise est passée à la formule « ".($fallback->name ?? 'par défaut').' ». Reprenez une formule payante dans « Mon abonnement » pour retrouver vos modules et vos livreurs.'],
            default => ['Création de courses suspendue', "Facture {$this->invoice->number} impayée ({$amount}). Tout reste consultable ; la création de courses reprend dès le paiement."],
        };

        return [
            'kind' => 'platform_billing',
            'title' => $title,
            'body' => $body,
            'invoice_id' => $this->invoice->id,
            'href' => '/admin/abonnement',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

<?php

namespace App\Http\Resources\PublicV1;

use App\Http\Controllers\Api\PublicV1\SharedLabelController;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\OrderEvent;
use App\Services\Couriers\CourierRatings;
use App\Services\Orders\Cancellations;
use App\Services\Orders\Reschedules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Course telle que l'expose l'API publique : contrat stable, documenté dans
 * public/docs/openapi.yaml (indépendant des écrans internes).
 *
 * @mixin Order
 */
class PublicOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'tracking_code' => $this->tracking_code,
            'merchant_reference' => $this->merchant_reference,
            'status' => $this->status->value,
            'status_label' => $this->statusLabel(),
            'tracking_url' => $this->company->url('/suivi/'.$this->tracking_code),
            // Contrat 1.5 : étiquette à imprimer sans connexion (lien signé, 7 jours), null quand il n'y a plus rien à imprimer
            'label_url' => SharedLabelController::url($this->resource),
            'delivery_code' => $this->delivery_code,
            'recipient' => [
                'name' => $this->recipient_name,
                'phone' => $this->recipient_phone,
                'phone2' => $this->recipient_phone2,
            ],
            'delivery' => [
                'zone_id' => $this->delivery_zone_id,
                'zone_name' => $this->whenLoaded('deliveryZone', fn () => $this->deliveryZone?->name),
                'address' => $this->delivery_address,
                'landmark' => $this->delivery_landmark,
                'scheduled_date' => $this->delivery_scheduled_date?->toDateString(),
                // Contrat 1.17 : expédition vers une autre ville (transporteur et référence une fois le colis à la gare)
                'is_shipping' => (bool) $this->is_shipping,
                'shipping' => $this->is_shipping ? ['city' => $this->shipping_city, 'carrier' => $this->shipping_carrier, 'reference' => $this->shipping_reference] : null,
            ],
            'pickup' => [
                'hub_id' => $this->pickup_hub_id,
                'zone_id' => $this->pickup_zone_id,
                'zone_name' => $this->whenLoaded('pickupZone', fn () => $this->pickupZone?->name),
                'address' => $this->pickup_address,
                'landmark' => $this->pickup_landmark,
                'contact_name' => $this->pickup_contact_name,
                'phone' => $this->pickup_phone,
            ],
            'from_warehouse' => $this->fromWarehouse(),
            'description' => $this->description,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'label' => $item->label,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
            ])),
            'amounts' => [
                'items_amount' => $this->items_amount,
                'delivery_fee' => $this->totalFees(),
                'fee_payer' => $this->fee_payer->value,
                'cod_amount' => $this->cod_amount,
                'collected_amount' => $this->collected_amount,
                'shipping_fee' => $this->is_shipping ? $this->shipping_fee : null,
            ],
            'attempts_count' => $this->attempts_count,
            // Échec de livraison : le marchand doit décider (relivrer, reporter ou faire revenir le colis)
            'needs_decision' => $this->needsDecision(),
            'return_requested' => (bool) $this->return_requested,
            // Contrat 1.11 : pourquoi le colis repart (refused, max_attempts, company, merchant)
            'return_cause' => $this->return_requested ? $this->return_cause?->value : null,
            // Contrat 1.15 : colis en retour réaffecté (code de la nouvelle course, ou de la course d'origine)
            'reassigned_to' => $this->resource->linkedCode('reassignedTo'),
            'reassigned_from' => $this->resource->linkedCode('reassignedFrom'),
            // Contrat 1.18 : modification demandée par l'e-commerçant, en attente de la validation de l'entreprise
            'pending_change' => ($change = $this->resource->pendingChange) ? [
                'changes' => $change->getAttribute('changes') ?? [],
                'fees' => ['from' => $change->fees_before, 'to' => $change->fees_after],
                'cod' => ['from' => $change->cod_before, 'to' => $change->cod_after],
                'requested_at' => $change->created_at?->toIso8601String(),
            ] : null,
            'last_incident' => $this->whenLoaded('lastIncidentReason', fn () => $this->lastIncidentReason?->label),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn (OrderEvent $e) => [
                'type' => $e->type->value,
                'status' => $e->to_status?->value,
                'note' => $e->note,
                'incident' => $e->incidentReason?->label,
                'rescheduled_to' => $e->rescheduled_to?->toDateString(),
                'at' => $e->created_at,
            ])),
            // Preuves : photos prises par le livreur, liens signés valables 24 h
            'proof' => $this->whenLoaded('attachments', fn () => [
                'delivered_at' => $this->delivered_at,
                'photos' => $this->attachments->filter(fn (OrderAttachment $a) => str_starts_with($a->type, 'photo_'))->values()->map(fn (OrderAttachment $a) => [
                    'type' => $a->type,
                    'url' => URL::temporarySignedRoute('public.attachments.show', now()->addDay(), ['attachment' => $a->id]),
                    'taken_at' => $a->created_at,
                ]),
            ]),
            // Contrat 1.3 : notes du livreur (l'e-commerçant peut-il encore noter, sa note, celle de son client)
            'ratings' => $this->whenLoaded('courierRatings', fn () => app(CourierRatings::class)->summaryFor($this->resource)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'delivered_at' => $this->delivered_at,
            'cancelled_at' => $this->cancelled_at,
            // Contrat 1.9 : qui a annulé (e-commerçant ou entreprise, personne, rôle) et pourquoi
            'cancellation' => Cancellations::describe($this->resource),
            // Contrat 1.10 : colis pas ramassé à sa date, nouvelle date demandée à l'e-commerçant
            'reschedule' => Reschedules::describe($this->resource),
            'returned_at' => $this->returned_at,
        ];
    }
}

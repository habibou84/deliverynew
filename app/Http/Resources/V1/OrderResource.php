<?php

namespace App\Http\Resources\V1;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Models\DoorPayment;
use App\Models\Order;
use App\Services\Couriers\CallProofs;
use App\Services\Couriers\CourierRatings;
use App\Services\Couriers\ParcelRelays;
use App\Services\Orders\AwaitingCourier;
use App\Services\Orders\Cancellations;
use App\Services\Orders\OrderService;
use App\Services\Orders\PaymentChoices;
use App\Services\Orders\Reschedules;
use App\Services\Payments\DoorPayments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isCourier = $user?->isCourier() ?? false;

        return [
            'id' => $this->id,
            'tracking_code' => $this->tracking_code,
            // Colis sur un bon de retour : remis depuis l'écran du bon
            'return_slip_id' => $this->return_slip_id,
            'merchant_reference' => $this->merchant_reference,
            'source' => $this->source,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'merchant_id' => $this->merchant_id,
            'merchant' => $this->whenLoaded('merchant', fn () => [
                'id' => $this->merchant->id,
                'business_name' => $this->merchant->business_name,
                'phone' => $this->merchant->phone,
            ]),

            'pickup' => [
                'hub_id' => $this->pickup_hub_id,
                'hub_name' => $this->whenLoaded('pickupHub', fn () => $this->pickupHub?->name),
                'zone_id' => $this->pickup_zone_id,
                'zone_name' => $this->whenLoaded('pickupZone', fn () => $this->pickupZone->name),
                'address' => $this->pickup_address,
                'landmark' => $this->pickup_landmark,
                'contact_name' => $this->pickup_contact_name,
                'phone' => $this->pickup_phone,
                'lat' => $this->pickup_lat,
                'lng' => $this->pickup_lng,
            ],
            'recipient' => [
                'id' => $this->recipient_id,
                'name' => $this->recipient_name,
                'phone' => $this->recipient_phone,
                'phone2' => $this->recipient_phone2,
            ],
            'delivery' => [
                'zone_id' => $this->delivery_zone_id,
                'zone_name' => $this->whenLoaded('deliveryZone', fn () => $this->deliveryZone->name),
                'address' => $this->delivery_address,
                'landmark' => $this->delivery_landmark,
                'lat' => $this->delivery_lat,
                'lng' => $this->delivery_lng,
                'scheduled_date' => $this->delivery_scheduled_date?->toDateString(),
                // Première date prévue, figée (la date de livraison suit les reports et devient le jour de la livraison)
                'first_date' => $this->first_delivery_date?->toDateString(),
                'time_slot' => $this->delivery_time_slot,
            ],
            // Commande préparée à l'entrepôt : pas de ramassage
            'from_warehouse' => $this->fromWarehouse(),
            'prepared_at' => $this->prepared_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'label' => $item->label,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'stock_state' => $item->stock_state,
            ])),
            // Zone d'expédition : colis déposé à une gare ou chez un transporteur
            'is_shipping' => $this->is_shipping,
            'shipping' => $this->when($this->is_shipping, fn () => [
                'city' => $this->shipping_city,
                'fee' => $this->shipping_fee,
                'carrier' => $this->shipping_carrier,
                'reference' => $this->shipping_reference,
                'fee_estimate' => $this->relationLoaded('deliveryZone') ? $this->deliveryZone?->shipping_fee_estimate : null,
            ]),
            'package' => [
                'description' => $this->description,
                'size' => $this->package_size,
                'weight_kg' => $this->weight_kg,
                'is_fragile' => $this->is_fragile,
                'is_express' => $this->is_express,
                'merchant_note' => $this->merchant_note,
            ],
            'amounts' => [
                'delivery_fee' => $this->delivery_fee,
                'surcharges_total' => $this->surcharges_total,
                'total_fees' => $this->totalFees(),
                'surcharges' => $this->pricing_details['surcharges'] ?? [],
                'fee_payer' => $this->fee_payer,
                'items_amount' => $this->items_amount,
                'cod_amount' => $this->cod_amount,
                'collected_amount' => $this->collected_amount,
            ],
            // Paiement à la porte (Wave ou Orange Money) confirmé tout seul (fiche seulement, pas pour l'e-commerçant)
            'door_payment' => $this->when($user?->merchant_id === null && ! $request->routeIs('*.index') && in_array($this->status, [OrderStatus::OutForDelivery, OrderStatus::Delivered], true), function () {
                $payment = app(DoorPayments::class)->latest($this->resource);

                return $payment?->status === DoorPayment::RECEIVED ? ['summary' => app(DoorPayments::class)->summary($payment), 'paid_at' => $payment->paid_at, 'reference' => $payment->reference()] : null;
            }),
            // Preuve d'appel : appels du livreur pour cette course (fiche seulement, jamais montrés à l'e-commerçant)
            'calls' => $this->when($user?->merchant_id === null && ! $request->routeIs('*.index') && app(CallProofs::class)->enabled($user?->company),
                fn () => app(CallProofs::class)->of($this->resource)),
            // Réponse du client au message du matin (mobile_money ou cash) ; « usual » : son choix habituel, sans réponse
            'payment_choice' => $this->when($this->payment_choice !== null || $this->payment_choice_asked_at !== null, fn () => [
                'choice' => $this->payment_choice,
                'label' => PaymentChoices::LABELS[$this->payment_choice] ?? null,
                'asked_at' => $this->payment_choice_asked_at,
                'answered_at' => $this->payment_choice_at,
                // Sur la fiche seulement (pas dans les listes)
                'usual' => $this->payment_choice === null && ! $request->routeIs('*.index') ? app(PaymentChoices::class)->usual($this->resource) : null,
            ]),
            // Le code de livraison est communiqué au destinataire par le marchand
            // (puis par WhatsApp en phase 3) ; jamais au livreur.
            'delivery_code' => $this->when(! $isCourier, fn () => $this->delivery_code),

            // Mission en cours confiée par le chemin retour (liste des courses de l'agence)
            'return_trip' => $this->when($user?->merchant_id === null && $this->resource->getAttribute('on_return_trip') !== null, fn () => (bool) $this->resource->getAttribute('on_return_trip')),
            'pickup_courier' => $this->whenLoaded('pickupCourier', fn () => $this->courierSummary($this->pickupCourier)),
            'delivery_courier' => $this->whenLoaded('deliveryCourier', fn () => $this->courierSummary($this->deliveryCourier)),
            'return_courier' => $this->whenLoaded('returnCourier', fn () => $this->courierSummary($this->returnCourier)),
            // Garde du colis : visible du personnel uniquement
            'held_by' => $this->when($user?->merchant_id === null && $this->relationLoaded('holder'), fn () => $this->holder ? [
                ...$this->courierSummary($this->holder),
                'since' => $this->held_since,
            ] : null),
            // Course reprise de l'ancienne application : son ancien numéro (personnel)
            'legacy_id' => $this->when($user?->merchant_id === null && $this->legacy_id !== null, fn () => $this->legacy_id),
            'legacy_conflict' => $this->when($user?->merchant_id === null && $this->legacy_conflict_at !== null, true),
            // Colis encore chez un autre livreur que celui qui livre : relais à faire avant le départ (personnel)
            'relay_needed' => $user?->merchant_id === null && ParcelRelays::needed($this->resource, $user?->company),
            // Sans livreur de ramassage ou de livraison : depuis quand, en retard ou non (dispatch)
            'awaiting_courier' => $this->when(
                $user?->merchant_id === null && ! $isCourier && $user?->company !== null,
                fn () => app(AwaitingCourier::class)->describe($this->resource, $user->company),
            ),
            'attempts_count' => $this->attempts_count,
            'max_attempts' => $this->max_attempts,
            // Colis non livré : décision attendue, ou décision déjà prise par le marchand
            'needs_decision' => $this->needsDecision(),
            'decision_editable' => $this->decisionEditable(),
            // Modifiable : tout (avant le ramassage), la livraison seulement, ou null
            'edit_scope' => OrderService::editScope($this->resource),
            // Modification de l'e-commerçant en attente de l'équipe
            'pending_change' => $this->whenLoaded('pendingChange', fn () => $this->pendingChange?->summary()),
            'merchant_decision' => $this->whenLoaded('merchantDecision', fn () => $this->merchantDecisionSummary()),
            'return_requested' => $this->return_requested,
            // Raison du retour : refus du client, tentatives épuisées, agence ou e-commerçant
            'return_cause' => $this->return_requested ? $this->return_cause?->value : null,
            // Colis en retour réaffecté : nouvelle course qui l'emporte ; course qui l'a repris, étiquette à changer
            'reassigned_to' => $this->reassigned_to_order_id ? ['id' => $this->reassigned_to_order_id, 'tracking_code' => $this->resource->linkedCode('reassignedTo')] : null,
            'reassigned_from' => $this->reassigned_from_order_id ? ['id' => $this->reassigned_from_order_id, 'tracking_code' => $this->resource->linkedCode('reassignedFrom')] : null,
            'label_to_change' => $this->resource->labelToChange(),
            'return_cause_label' => $this->return_requested ? ($request->user()?->merchant_id !== null ? $this->return_cause?->merchantLabel() : $this->return_cause?->label()) : null,
            'last_incident' => $this->whenLoaded('lastIncidentReason', fn () => $this->lastIncidentReason ? [
                'id' => $this->lastIncidentReason->id,
                'label' => $this->lastIncidentReason->label,
            ] : null),
            'cancel_reason' => $this->cancel_reason,
            // Contrat 1.9 : qui a annulé (e-commerçant ou entreprise, personne, rôle) et pourquoi
            'cancellation' => Cancellations::describe($this->resource),
            // Colis pas ramassé à sa date : à reporter, et demande de nouvelle date en cours
            'to_reschedule' => $this->resource->needsReschedule(today()->toDateString()),
            'reschedule' => Reschedules::describe($this->resource),
            'lost_at' => $this->lost_at,
            'lost_reason' => $this->lost_reason,

            // Notes du livreur : peut-on encore le noter, note de l'e-commerçant, note du client
            'ratings' => $this->whenLoaded('courierRatings', fn () => app(CourierRatings::class)->summaryFor($this->resource)),
            'events' => OrderEventResource::collection($this->whenLoaded('events')),
            'expenses' => OrderExpenseResource::collection($this->whenLoaded('expenses')),
            'assignments' => $this->when(
                $user?->merchant_id === null,
                fn () => OrderAssignmentResource::collection($this->whenLoaded('assignments')),
            ),

            'confirmed_at' => $this->confirmed_at,
            'picked_up_at' => $this->picked_up_at,
            'delivered_at' => $this->delivered_at,
            // Livrée hors connexion avec un code client incorrect, pas encore vérifiée
            'delivery_code_unverified_at' => $this->when($user?->merchant_id === null, fn () => $this->delivery_code_unverified_at),
            'returned_at' => $this->returned_at,
            'cancelled_at' => $this->cancelled_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Décision du marchand encore d'actualité (report en cours, retour pas encore parti).
     *
     * @return array{kind: string, date: ?string, by: ?string, at: mixed}|null
     */
    private function merchantDecisionSummary(): ?array
    {
        $event = $this->merchantDecision;
        if (! $event) {
            return null;
        }

        $redeliver = $event->to_status === OrderStatus::Rescheduled && $this->status === OrderStatus::Rescheduled;
        $return = $event->type === OrderEventType::ReturnRequested && $this->return_requested
            && ! in_array($this->status, [OrderStatus::ReturnAssigned, OrderStatus::Returning, OrderStatus::Returned], true);

        return $redeliver || $return ? [
            'kind' => $redeliver ? 'redeliver' : 'return',
            'date' => $redeliver ? $event->rescheduled_to?->toDateString() : null,
            'by' => $event->actor_name,
            'at' => $event->created_at,
        ] : null;
    }

    private function courierSummary($courier): ?array
    {
        return $courier ? [
            'id' => $courier->id,
            'name' => $courier->user?->name,
            'phone' => $courier->user?->phone,
        ] : null;
    }
}

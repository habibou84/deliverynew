<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\FeePayer;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\ReturnCause;
use App\Enums\Role;
use App\Models\Concerns\BelongsToCompany;
use App\Support\PhoneNumber;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    // Alphabet sans caractères ambigus (0/O, 1/I/L) pour les codes de suivi
    private const TRACKING_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $fillable = [
        'company_id',
        'merchant_id',
        'merchant_reference',
        'source',
        'merchant_alerts_muted',
        'created_by',
        'pickup_zone_id',
        'pickup_hub_id',
        'pickup_address',
        'pickup_landmark',
        'pickup_contact_name',
        'pickup_phone',
        'pickup_lat',
        'pickup_lng',
        'recipient_id',
        'recipient_name',
        'recipient_phone',
        'recipient_phone2',
        'delivery_zone_id',
        'delivery_address',
        'delivery_landmark',
        'delivery_lat',
        'delivery_lng',
        'delivery_scheduled_date',
        'delivery_time_slot',
        'is_shipping',
        'shipping_city',
        'description',
        'package_size',
        'weight_kg',
        'is_fragile',
        'is_express',
        'merchant_note',
        'delivery_fee',
        'surcharges_total',
        'premium_discount',
        'pricing_details',
        'fee_payer',
        'items_amount',
        'cod_amount',
        'max_attempts',
        'delivery_code',
    ];

    protected $hidden = ['delivery_code', 'rating_token'];

    protected function casts(): array
    {
        return [
            'premium_discount' => 'integer',
            'merchant_alerts_muted' => 'boolean',
            'status' => OrderStatus::class,
            'fee_payer' => FeePayer::class,
            'pricing_details' => 'array',
            'delivery_code' => 'encrypted',
            'pickup_lat' => 'float',
            'pickup_lng' => 'float',
            'delivery_lat' => 'float',
            'delivery_lng' => 'float',
            'weight_kg' => 'float',
            'is_fragile' => 'boolean',
            'is_express' => 'boolean',
            'is_shipping' => 'boolean',
            'shipping_fee' => 'integer',
            'return_requested' => 'boolean',
            'return_cause' => ReturnCause::class,
            'is_test' => 'boolean',
            'delivery_fee' => 'integer',
            'surcharges_total' => 'integer',
            'items_amount' => 'integer',
            'cod_amount' => 'integer',
            'collected_amount' => 'integer',
            'attempts_count' => 'integer',
            'max_attempts' => 'integer',
            'delivery_scheduled_date' => 'date:Y-m-d',
            'first_delivery_date' => 'date:Y-m-d',
            'confirmed_at' => 'datetime',
            'prepared_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'pro_billed_at' => 'datetime',
            'payment_choice_asked_at' => 'datetime',
            'payment_choice_at' => 'datetime',
            'rating_requested_at' => 'datetime',
            'delivery_code_unverified_at' => 'datetime',
            'held_since' => 'datetime',
            'legacy_synced_at' => 'datetime',
            'legacy_conflict_at' => 'datetime',
            'legacy_purged_at' => 'datetime',
            'legacy_deleted_at' => 'datetime',
            'legacy_deleted_kept_at' => 'datetime',
            'lost_at' => 'datetime',
            'hold_escalated_at' => 'datetime',
            'hold_alerted_at' => 'datetime',
            'returned_at' => 'datetime',
            'label_confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'unassigned_alerted_at' => 'datetime',
            'unassigned_escalated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->tracking_code ??= static::generateTrackingCode();
            $order->delivery_code ??= str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $order->status ??= OrderStatus::Pending;
        });

        // Heure d'entrée dans le statut : base du délai « sans livreur » ; un nouveau statut
        // relance le décompte et les alertes
        static::saving(function (Order $order) {
            // Première date de livraison prévue : fixée une fois, jamais changée par les reports ni la livraison
            $order->first_delivery_date ??= ($order->delivery_scheduled_date ?? $order->created_at ?? now())->toDateString();
            if (! $order->exists || $order->isDirty('status')) {
                $order->status_changed_at = now();
                $order->unassigned_alerted_at = null;
                $order->unassigned_escalated_at = null;
            }
        });
    }

    public static function generateTrackingCode(): string
    {
        do {
            $random = '';
            for ($i = 0; $i < 8; $i++) {
                $random .= self::TRACKING_ALPHABET[random_int(0, strlen(self::TRACKING_ALPHABET) - 1)];
            }
            $code = 'LV-'.substr($random, 0, 4).'-'.substr($random, 4);
        } while (static::withoutGlobalScopes()->where('tracking_code', $code)->exists());

        return $code;
    }

    protected function recipientPhone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    protected function recipientPhone2(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    protected function pickupPhone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** Personne qui a annulé ou refusé la course */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function pickupZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'pickup_zone_id');
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'delivery_zone_id');
    }

    public function pickupHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'pickup_hub_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function pickupCourier(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'pickup_courier_id');
    }

    /** Avis sur le livreur (destinataire, e-commerçant) */
    public function courierRatings(): HasMany
    {
        return $this->hasMany(CourierRating::class);
    }

    public function deliveryCourier(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'delivery_courier_id');
    }

    public function returnCourier(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'return_courier_id');
    }

    public function returnSlip(): BelongsTo
    {
        return $this->belongsTo(ReturnSlip::class);
    }

    /**
     * Livreur qui a le colis en main (pas encore rendu au dépôt, livré ou retourné).
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'held_by_courier_id');
    }

    /**
     * Le colis passe dans les mains d'un livreur, ou revient au dépôt (null).
     */
    public function handTo(?int $courierId): void
    {
        if ($courierId === $this->held_by_courier_id) {
            return;
        }

        $this->held_by_courier_id = $courierId;
        $this->held_since = $courierId ? now() : null;
        $this->hold_alerted_at = null;
        $this->hold_escalated_at = null;
    }

    /** Nouvelle course partie avec ce colis (statut « Réaffecté ») */
    public function reassignedTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reassigned_to_order_id');
    }

    /** Course en retour dont cette course a repris le colis */
    public function reassignedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reassigned_from_order_id');
    }

    /** Code de la course liée par une réaffectation (sans charger la relation dans les listes) */
    public function linkedCode(string $relation): ?string
    {
        $id = $relation === 'reassignedTo' ? $this->reassigned_to_order_id : $this->reassigned_from_order_id;
        if ($id === null) {
            return null;
        }

        return $this->relationLoaded($relation)
            ? $this->getRelation($relation)?->tracking_code
            : self::withoutGlobalScopes()->whereKey($id)->value('tracking_code');
    }

    /** Colis repris d'une autre course : l'étiquette doit être remplacée, tant que ce n'est pas confirmé */
    public function labelToChange(): bool
    {
        return $this->reassigned_from_order_id !== null && $this->label_confirmed_at === null && ! $this->status->isFinal();
    }

    public function lastIncidentReason(): BelongsTo
    {
        return $this->belongsTo(IncidentReason::class, 'last_incident_reason_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(OrderAssignment::class);
    }

    /** Modification de l'e-commerçant en attente de l'équipe */
    public function pendingChange(): HasOne
    {
        return $this->hasOne(OrderChangeRequest::class)->where('status', OrderChangeRequest::PENDING)->latestOfMany();
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }

    public function cashCollection(): HasOne
    {
        return $this->hasOne(CashCollection::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(OrderExpense::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(OrderAttachment::class);
    }

    /**
     * Dernière décision prise par le marchand sur un colis non livré : report ou retour demandé.
     */
    public function merchantDecision(): HasOne
    {
        return $this->hasOne(OrderEvent::class)->ofMany(['id' => 'max'], fn (Builder $q) => $q
            ->whereIn('actor_role', [Role::MerchantOwner->value, Role::MerchantStaff->value])
            ->where(fn (Builder $q) => $q->where('type', OrderEventType::ReturnRequested->value)
                ->orWhere(fn (Builder $q) => $q->where('type', OrderEventType::StatusChanged->value)->where('to_status', OrderStatus::Rescheduled->value))));
    }

    /**
     * Le colis repart chez l'e-commerçant. La première raison reste (un colis refusé par le client reste « refusé »
     * même si l'agence organise ensuite le retour).
     */
    public function markForReturn(ReturnCause $cause): void
    {
        if (! $this->return_requested || $this->return_cause === null) {
            $this->return_cause = $cause;
        }
        $this->return_requested = true;
    }

    /**
     * Une décision est-elle attendue ? Échec de livraison sans retour demandé, sans report
     * et sans livreur reparti : la file « À décider » de l'agence et « À régler » du marchand.
     */
    public function needsDecision(): bool
    {
        return $this->status === OrderStatus::DeliveryFailed
            && ! $this->return_requested
            && ! $this->assignments()->active()->exists();
    }

    /**
     * Report encore modifiable (nouvelle date ou retour) : aucun livreur n'est reparti avec le colis.
     */
    public function decisionEditable(): bool
    {
        return $this->status === OrderStatus::Rescheduled && ! $this->assignments()->active()->exists();
    }

    /** Même règle, en requête */
    public function scopeNeedingDecision(Builder $query): Builder
    {
        return $query->where('status', OrderStatus::DeliveryFailed)
            ->where('return_requested', false)
            ->whereDoesntHave('assignments', fn ($q) => $q->active());
    }

    /** Jour de livraison : la date prévue, sinon le jour de création */
    public const DELIVERY_DAY_SQL = 'COALESCE(DATE(orders.delivery_scheduled_date), DATE(orders.created_at))';

    /**
     * Courses d'une période, selon leur jour de livraison (« delivery ») ou leur jour de création (« created ») :
     * une course reportée de lundi à mercredi passe au mercredi.
     */
    public function scopeForPeriod(Builder $query, ?string $from, ?string $to, string $basis = 'created'): Builder
    {
        if ($basis !== 'delivery') {
            // Bornes sur created_at lui-même (et non DATE(created_at)) : l'index (company_id, created_at) sert
            return $query
                ->when($from, fn ($q) => $q->where('orders.created_at', '>=', Carbon::parse($from)->startOfDay()))
                ->when($to, fn ($q) => $q->where('orders.created_at', '<', Carbon::parse($to)->addDay()->startOfDay()));
        }

        // Comparaison sur l'expression exacte : index fonctionnel orders_company_delivery_day_index (PostgreSQL)
        return $query
            ->when($from, fn ($q) => $q->whereRaw(self::DELIVERY_DAY_SQL.' >= ?', [$from]))
            ->when($to, fn ($q) => $q->whereRaw(self::DELIVERY_DAY_SQL.' <= ?', [$to]));
    }

    /**
     * Courses dues au plus tard ce jour-là (jour de livraison passé ou égal) : le travail du jour et les retards.
     */
    public function scopeDueBy(Builder $query, string $day): Builder
    {
        return $query->whereRaw(self::DELIVERY_DAY_SQL.' <= ?', [$day]);
    }

    /**
     * Courses d'un jour pour la liste de l'agence : seulement celles à livrer ce jour-là. Les retards ont leur
     * propre file (« En retard »).
     */
    public function scopeOfDay(Builder $query, string $day): Builder
    {
        return $query->whereRaw(self::DELIVERY_DAY_SQL.' = ?', [$day]);
    }

    /**
     * En retard : jour de livraison passé et course toujours en cours. Pour demain, les courses d'aujourd'hui ne
     * sont pas encore en retard. Les retours demandés n'y sont pas : ils ont leur file « À retourner ».
     */
    public function scopeOverdue(Builder $query, string $day): Builder
    {
        $final = OrderStatus::values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isFinal()));

        return $query->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [min($day, today()->toDateString())])
            ->whereNotIn('status', $final)
            ->where('return_requested', false);
    }

    /** Statuts d'un colis pas encore parti chez le livreur (ramassage pas commencé) */
    public const NOT_PICKED_STATUSES = [OrderStatus::Confirmed, OrderStatus::PickupAssigned];

    /**
     * À reporter : jour de livraison passé et colis pas encore ramassé (ramassage pas commencé). Cachées chez les
     * livreurs et hors de l'assignation tant que la date n'est pas actualisée (dispatch ou e-commerçant).
     */
    public function scopeToReschedule(Builder $query, string $today): Builder
    {
        return $query->whereIn('orders.status', OrderStatus::values(self::NOT_PICKED_STATUSES))
            ->whereNull('orders.pickup_hub_id')
            ->where('orders.return_requested', false)
            ->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [$today]);
    }

    /** Tout sauf les courses à reporter (voir scopeToReschedule) */
    public function scopeWithoutToReschedule(Builder $query, string $today): Builder
    {
        return $query->where(fn ($q) => $q->whereNotIn('orders.status', OrderStatus::values(self::NOT_PICKED_STATUSES))
            ->orWhereNotNull('orders.pickup_hub_id')
            ->orWhere('orders.return_requested', true)
            ->orWhereRaw(self::DELIVERY_DAY_SQL.' >= ?', [$today]));
    }

    /** Colis à reporter (voir scopeToReschedule) */
    public function needsReschedule(string $today): bool
    {
        return in_array($this->status, self::NOT_PICKED_STATUSES, true) && $this->pickup_hub_id === null && ! $this->return_requested
            && ($this->delivery_scheduled_date ?? $this->created_at)->toDateString() < $today;
    }

    public function rescheduleRequest(): BelongsTo
    {
        return $this->belongsTo(RescheduleRequest::class);
    }

    /**
     * Non traitées : jour de livraison dépassé (avant aujourd'hui) et course pas terminée, retours demandés compris.
     */
    /**
     * Retard récent : date de livraison dépassée depuis au plus ce nombre de jours (hier et avant-hier). Au-delà, la
     * course est « non traitée » depuis longtemps : elle sort de la file « À régler » du poste de pilotage.
     */
    public const RECENT_OVERDUE_DAYS = 2;

    /** Âge du retard : « recent » (hier, avant-hier), « old » (plus de 2 jours) ; null : tous */
    public function scopeOverdueAge(Builder $query, ?string $age): Builder
    {
        $limit = today()->subDays(self::RECENT_OVERDUE_DAYS)->toDateString();

        return match ($age) {
            'recent' => $query->whereRaw(self::DELIVERY_DAY_SQL.' >= ?', [$limit]),
            'old' => $query->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [$limit]),
            default => $query,
        };
    }

    public function scopeUntreated(Builder $query): Builder
    {
        $final = OrderStatus::values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isFinal()));

        return $query->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [today()->toDateString()])->whereNotIn('status', $final);
    }

    /** Colis ramassés (chez un livreur ou au dépôt) dont la date de livraison est dépassée : à renvoyer ou à reporter */
    public const PICKED_LATE_STATUSES = [
        OrderStatus::PickedUp, OrderStatus::AtHub, OrderStatus::DeliveryAssigned, OrderStatus::DeliveryFailed, OrderStatus::Rescheduled,
    ];

    /** Ramassé, date de livraison dépassée, retour pas encore décidé (hors commandes d'entrepôt) */
    public function scopePickedLate(Builder $query): Builder
    {
        return $query->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [today()->toDateString()])
            ->whereIn('orders.status', OrderStatus::values(self::PICKED_LATE_STATUSES))
            ->where('orders.return_requested', false)
            ->whereNull('orders.pickup_hub_id');
    }

    public function activeAssignment(AssignmentType $type): ?OrderAssignment
    {
        return $this->assignments()->active()->where('type', $type->value)->latest('id')->first();
    }

    /**
     * Courses visibles par un utilisateur : toute l'entreprise pour le personnel,
     * celles du marchand pour ses comptes, celles qui lui ont été assignées pour un livreur.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->merchant_id !== null) {
            return $query->where('merchant_id', $user->merchant_id);
        }

        if ($user->isCourier()) {
            return $query->whereHas('assignments', fn ($q) => $q->where('courier_id', $user->courier?->id ?? 0)
                ->whereNotIn('status', [AssignmentStatus::Refused->value, AssignmentStatus::Cancelled->value]));
        }

        return $query;
    }

    /**
     * Total à encaisser auprès du destinataire.
     */
    public static function computeCodAmount(int $itemsAmount, int $fees, FeePayer $payer): int
    {
        return $itemsAmount + ($payer === FeePayer::Recipient ? $fees : 0);
    }

    /**
     * Libellé du statut : un colis d'une zone d'expédition « livré » a été remis au transporteur.
     */
    public function statusLabel(): string
    {
        return match (true) {
            $this->is_shipping && $this->status === OrderStatus::Delivered => 'Expédié',
            $this->fromWarehouse() && $this->status === OrderStatus::Confirmed => 'À préparer',
            $this->fromWarehouse() && $this->status === OrderStatus::AtHub => 'Préparé au dépôt',
            $this->fromWarehouse() && $this->status === OrderStatus::Returned => 'Remis en stock',
            default => $this->status->label(),
        };
    }

    /**
     * Commande préparée dans un entrepôt de l'entreprise : pas de ramassage chez le marchand.
     */
    public function fromWarehouse(): bool
    {
        return $this->pickup_hub_id !== null;
    }

    public function totalFees(): int
    {
        return $this->delivery_fee + $this->surcharges_total;
    }
}

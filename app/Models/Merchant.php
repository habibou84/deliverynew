<?php

namespace App\Models;

use App\Enums\FeePayer;
use App\Enums\MerchantStatus;
use App\Enums\NotificationEvent;
use App\Models\Concerns\BelongsToCompany;
use App\Support\PhoneNumber;
use Database\Factories\MerchantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Merchant extends Model
{
    /** @use HasFactory<MerchantFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'business_name',
        'contact_name',
        'phone',
        'whatsapp_phone',
        'email',
        'pickup_zone_id',
        'pickup_address',
        'pickup_landmark',
        'pickup_lat',
        'pickup_lng',
        'pickup_location_source',
        'pickup_located_at',
        'pickup_location_accuracy',
        'pricing_grid_id',
        'default_fee_payer',
        'status',
        'notes',
        'shop_slug',
        'shop_enabled',
        'shop_intro',
        'shop_fee_payer',
    ];

    protected function casts(): array
    {
        return [
            'premium_level_since' => 'datetime',
            'live_plan_until' => 'datetime',
            'live_welcome_cards_at' => 'datetime',
            'live_wa_connected_at' => 'datetime',
            'live_extra_cards' => 'integer',
            'live_credit' => 'integer',
            'live_order_credits' => 'integer',
            'live_orders_used' => 'integer',
            'live_orders_bonus' => 'integer',
            'default_fee_payer' => FeePayer::class,
            'status' => MerchantStatus::class,
            'pickup_lat' => 'float',
            'is_test' => 'boolean',
            'pickup_lng' => 'float',
            'pickup_located_at' => 'datetime',
            'pickup_location_accuracy' => 'integer',
            'shop_enabled' => 'boolean',
            'shop_fee_payer' => FeePayer::class,
        ];
    }

    public const LOCATION_MERCHANT = 'merchant';

    public const LOCATION_STAFF = 'staff';

    public const LOCATION_COURIER = 'courier';

    public function hasPickupLocation(): bool
    {
        return $this->pickup_lat !== null && $this->pickup_lng !== null;
    }

    /**
     * Lieu de ramassage reconnu : une zone de l'entreprise toujours proposée, où elle ramasse, hors expédition.
     * Sinon le point de départ est à choisir à la prochaine course.
     */
    public function hasUsablePickupZone(): bool
    {
        return $this->pickup_zone_id !== null && Zone::forCompany($this->company_id)->pickup()
            ->where('is_shipping', false)->whereKey($this->pickup_zone_id)->exists();
    }

    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    protected function whatsappPhone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function pickupZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'pickup_zone_id');
    }

    public function pricingGrid(): BelongsTo
    {
        return $this->belongsTo(PricingGrid::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(MerchantLedgerEntry::class);
    }

    public function paymentMethods(): HasMany
    {
        return $this->hasMany(MerchantPaymentMethod::class)->orderByDesc('is_preferred')->orderBy('id');
    }

    public function paymentMethodEvents(): HasMany
    {
        return $this->hasMany(MerchantPaymentMethodEvent::class)->latest('id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(MerchantPayout::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(Recipient::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function scheduledReports(): HasMany
    {
        return $this->hasMany(ScheduledReport::class);
    }

    /**
     * Le marchand est-il prévenu de cet événement (notification ou WhatsApp) ? C'est l'agence qui décide, pour
     * tous ses e-commerçants : ils ne choisissent plus leurs messages automatiques.
     */
    public function wantsNotification(NotificationEvent $event): bool
    {
        return Company::find($this->company_id)?->merchantWantsByDefault($event) ?? $event->enabledByDefault();
    }

    /**
     * Appareils (téléphones, navigateurs) des comptes du marchand abonnés aux notifications push.
     */
    public function pushSubscriptions(): Builder
    {
        return PushSubscription::whereIn('user_id', User::withoutGlobalScopes()->where('merchant_id', $this->id)->where('status', 'active')->select('id'));
    }

    /**
     * Numéro qui reçoit les messages WhatsApp du marchand.
     */
    public function messagingPhone(): ?string
    {
        return $this->whatsapp_phone ?: $this->phone;
    }

    public function isActive(): bool
    {
        return $this->status === MerchantStatus::Active;
    }

    /** Niveau Premium du marchand chez son entreprise (revu chaque mois) */
    public function premiumLevel(): BelongsTo
    {
        return $this->belongsTo(PremiumLevel::class);
    }
}

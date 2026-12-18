<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\NotificationEvent;
use App\Enums\PlatformFeature;
use App\Enums\WhatsAppTemplate;
use App\Services\Connect\Directory;
use App\Services\Platform\DeliveryBilling;
use App\Services\Platform\Features;
use App\Services\Platform\MarchandLink;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'phone',
        'email',
        'address',
        'tagline',
        'currency',
        'timezone',
        'auto_confirm_orders',
        'validation_mode',
        'merchant_edit_approval',
        'relay_required',
        'relays_enabled',
        'default_max_attempts',
        'require_delivery_code',
        'offline_courier_actions',
        'return_confirmation',
        'parcel_self_drop',
        'return_fee_percent',
        'notify_recipients',
        'ask_recipient_rating',
        'rating_alert_threshold',
        'sms_fallback',
        'merchant_push_first',
        'whatsapp_orders',
        'merchant_signup',
        'merchant_signup_verify',
        'appearance',
        'weekly_report',
        'field_alert_reminder_minutes',
        'parcel_hold_alert_hours',
        'cash_alert_hours',
        'cash_alert_amount',
        'cash_alert_courier',
        'cash_close_reminder_at',
        'cash_close_summary',
        'cash_close_reminded_on',
        'pickup_mission_custody',
        'depot_closes_at',
        'pickup_assign_alert_minutes',
        'daily_cutoff_time',
        'delivery_assign_alert_minutes',
        // Ramassages confiés selon le planning des livreurs : off, trial (essai), on
        'auto_pickup',
        // Acceptation des missions : choose (le livreur accepte ou refuse), report (d'office, empêchement possible), auto
        'mission_acceptance',
        'unreachable_minutes',
        'late_pickup_alert_minutes',
        'reschedule_evening',
        'reschedule_evening_time',
        'reschedule_channel',
        'reschedule_no_answer',
        'payment_ask',
        'payment_ask_time',
        'wave_door_link',
        'orange_door_number',
        'orange_door_fee_percent',
        'merchant_whatsapp_events', 'merchant_messages_locked', 'message_settings',
        // Alerte « livreur libre avec des ramassages près de lui »
        'courier_available_alert',
        // Annuaire des entreprises de livraison (jibiat.com/annuaire, Jibiat Marchand)
        'directory_listed',
        'directory_pitch',
        // Livraison du jour même confiée automatiquement : off, trial (essai), on
        'auto_delivery',
        'auto_delivery_max_cod',
        'same_courier_delivery',
        // Chemin retour : off, trial (essai), on ; livraisons de départ restantes qui lancent le retour ;
        // colis au minimum pour se déplacer ; colis retour au maximum par livreur (null : sans limite)
        'return_trips',
        'return_trips_remaining',
        'return_trips_min_parcels',
        'return_trips_max_parcels',
        // Heure limite différente certains jours : {"6": "12:00"} (1 = lundi … 7 = dimanche)
        'cutoff_by_day',
        // Conseil d'ouverture ou de fermeture de la journée : {enabled, min_couriers, seen_minutes, margin_minutes}
        'day_advice',
        // Cartes Membre Premium Jibiat Marchand : offertes toutes seules aux marchands qui remplissent les conditions
        'premium_auto',
        // Connexion WhatsApp par QR code (non officielle) : autorisée depuis la console seulement
        'whatsapp_qr_enabled',
        'status',
        'plan_id',
        'must_choose_plan',
        'plan_started_at',
        'trial_ends_at',
    ];

    /** Empreinte de la clé de reprise : jamais renvoyée */
    protected $hidden = ['wave_gateway_token', 'wave_gateway_key', 'wave_gateway_pin', 'legacy_import_key_hash', 'legacy_switch_key_hash', 'legacy_sync_key'];

    protected function casts(): array
    {
        return [
            'billing_cycle_from' => 'date',
            'live_offered' => 'boolean',
            'ai_trial_started_at' => 'datetime',
            'ai_trial_ends_at' => 'datetime',
            'ai_started_at' => 'datetime',
            'ai_stop_at' => 'datetime',
            'ai_paid_until' => 'date',
            'ai_alerts' => 'array',
            'ai_disabled' => 'boolean',
            'extra_couriers' => 'integer',
            'auto_confirm_orders' => 'boolean',
            'default_max_attempts' => 'integer',
            'require_delivery_code' => 'boolean',
            'relay_required' => 'boolean',
            'relays_enabled' => 'boolean',
            'offline_courier_actions' => 'boolean',
            'return_confirmation' => 'boolean',
            'parcel_self_drop' => 'boolean',
            'return_fee_percent' => 'integer',
            'notify_recipients' => 'boolean',
            'ask_recipient_rating' => 'boolean',
            'rating_alert_threshold' => 'float',
            'sms_fallback' => 'boolean',
            'merchant_push_first' => 'boolean',
            'whatsapp_orders' => 'boolean',
            'merchant_signup' => 'boolean',
            'merchant_signup_verify' => 'boolean',
            'appearance' => 'array',
            'weekly_report' => 'boolean',
            'weekly_report_sent_at' => 'datetime',
            'custom_domain_checked_at' => 'datetime',
            'field_alert_reminder_minutes' => 'integer',
            'parcel_hold_alert_hours' => 'integer',
            'cash_alert_hours' => 'integer',
            'cash_alert_amount' => 'integer',
            'cash_alert_courier' => 'boolean',
            'cash_close_summary' => 'boolean',
            'cash_close_reminded_on' => 'date',
            'pickup_assign_alert_minutes' => 'integer',
            'cutoff_alerted_on' => 'date:Y-m-d',
            'deliveries_closed_on' => 'date:Y-m-d',
            'deliveries_closed_at' => 'datetime',
            'delivery_assign_alert_minutes' => 'integer',
            'planning_digest_sent_on' => 'date:Y-m-d',
            'unreachable_minutes' => 'integer',
            'late_pickup_alert_minutes' => 'integer',
            'reschedule_evening' => 'boolean',
            'payment_ask' => 'boolean',
            'wave_gateway_seen_at' => 'datetime',
            'wave_gateway_health' => 'array',
            'merchant_whatsapp_events' => 'array',
            'message_settings' => 'array',
            'day_advice' => 'array',
            'cutoff_extended_on' => 'date:Y-m-d',
            'day_advice_dismissed' => 'array',
            'merchant_messages_locked' => 'boolean',
            'reschedule_evening_sent_on' => 'date',
            'courier_available_alert' => 'boolean',
            'directory_listed' => 'boolean',
            'premium_auto' => 'boolean',
            'premium_reviewed_at' => 'datetime',
            'whatsapp_qr_enabled' => 'boolean',
            'premium_quota' => 'integer',
            'automation_paused_at' => 'datetime',
            'setup_skipped' => 'array',
            'setup_test_delivered_at' => 'datetime',
            'auto_delivery_max_cod' => 'integer',
            'same_courier_delivery' => 'boolean',
            'return_trips_remaining' => 'integer',
            'return_trips_min_parcels' => 'integer',
            'return_trips_max_parcels' => 'integer',
            'status' => CompanyStatus::class,
            'trial_ends_at' => 'date:Y-m-d',
            'must_choose_plan' => 'boolean',
            'billing_mode_since' => 'date:Y-m-d',
            'pro_credits' => 'integer',
            'pro_exhausted_on' => 'date:Y-m-d',
            'pro_enabled' => 'boolean',
            'pro_welcomed_at' => 'datetime',
            'pro_low_alerted_at' => 'datetime',
            'ai_credits' => 'integer',
            'plan_started_at' => 'date:Y-m-d',
            'legacy_import_key_expires_at' => 'datetime',
            'legacy_import_used_at' => 'datetime',
            'legacy_switch_at' => 'datetime',
            'legacy_switch_preview' => 'array',
            'cancel_rules' => 'array',
            'legacy_sync_key' => 'encrypted',
            'legacy_sync_enabled' => 'boolean',
            'legacy_paid_settles_courier' => 'boolean',
            'legacy_sync_last_at' => 'datetime',
            'legacy_sync_stats' => 'array',
            'legacy_accounts_last_at' => 'datetime',
            'legacy_accounts_stats' => 'array',
            'legacy_module_checked_at' => 'datetime',
            'legacy_orders_imported_at' => 'datetime',
            'legacy_orders_started_at' => 'datetime',
            'legacy_balances_validated_at' => 'datetime',
        ];
    }

    /** Modes de validation des courses */
    /** Après une mission ramassage : le livreur garde les colis, les rapporte au dépôt, ou au choix du dispatch */
    public const CUSTODY_KEEP = 'keep';

    public const CUSTODY_DEPOT = 'depot';

    public const CUSTODY_CHOOSE = 'choose';

    /** Assignation automatique : désactivée, à l'essai (le choix est noté, rien n'est envoyé), active */
    public const AUTO_OFF = 'off';

    public const AUTO_TRIAL = 'trial';

    public const AUTO_ON = 'on';

    /** Acceptation des missions : le livreur accepte ou refuse, acceptées d'office (empêchement possible), acceptées d'office */
    public const ACCEPT_CHOOSE = 'choose';

    public const ACCEPT_REPORT = 'report';

    public const ACCEPT_AUTO = 'auto';

    public const ACCEPT_MODES = [self::ACCEPT_CHOOSE, self::ACCEPT_REPORT, self::ACCEPT_AUTO];

    /** Heure limite par jour de la semaine : {"6": "12:00"} ; les jours laissés vides suivent l'heure commune */
    protected function cutoffByDay(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? json_decode($value, true) : null,
            set: function (?array $value) {
                $days = collect($value ?? [])->filter(fn ($t, $d) => $t && (int) $d >= 1 && (int) $d <= 7)->mapWithKeys(fn ($t, $d) => [(string) $d => substr($t, 0, 5)]);

                return $days->isEmpty() ? null : $days->toJson();
            },
        );
    }

    /**
     * Heure limite d'un jour (AAAA-MM-JJ, aujourd'hui par défaut, heure de l'entreprise) : celle de ce jour de la
     * semaine si l'administrateur l'a réglée, sinon l'heure limite commune. Null : pas d'heure limite.
     */
    public function cutoffFor(?string $date = null): ?string
    {
        $now = CarbonImmutable::now($this->timezone ?: config('app.timezone'));
        $day = $date ? CarbonImmutable::parse($date) : $now;
        // Journée rouverte : heure limite repoussée pour aujourd'hui seulement
        if ($this->cutoff_extended_to && $this->cutoff_extended_on?->toDateString() === $now->toDateString() && $day->toDateString() === $now->toDateString()) {
            return $this->cutoff_extended_to;
        }

        return ($this->cutoff_by_day ?? [])[(string) $day->isoWeekday()] ?? $this->daily_cutoff_time;
    }

    /** Critères du conseil d'ouverture ou de fermeture de la journée */
    public const DAY_ADVICE_DEFAULTS = ['enabled' => true, 'min_couriers' => 2, 'seen_minutes' => 30, 'margin_minutes' => 90];

    /** @return array{enabled: bool, min_couriers: int, seen_minutes: int, margin_minutes: int} */
    public function dayAdvice(): array
    {
        return [...self::DAY_ADVICE_DEFAULTS, ...($this->day_advice ?? [])];
    }

    /**
     * L'entreprise a repris l'ancienne application et la reprise est encore ouverte sur la plateforme (interrupteur
     * de la console) : ses menus propres à la reprise, dont « Adresses de l'ancienne application », sont visibles.
     */
    public function usesLegacy(): bool
    {
        return $this->legacy_import_used_at !== null && $this->hasFeature(PlatformFeature::Legacy);
    }

    /** Automatisation suspendue (bouton du planning) : plus d'assignation ni de passage au remplaçant, les alertes restent */
    public function automationPaused(): bool
    {
        return $this->automation_paused_at !== null;
    }

    /** Modifications des e-commerçants : tout de suite, à valider si le prix change, toujours à valider */
    public const EDIT_APPROVAL_MODES = ['never', 'price', 'always'];

    public const VALIDATION_MANUAL = 'manual';

    public const VALIDATION_AUTO = 'auto';

    public const VALIDATION_RULES = 'rules';

    protected static function booted(): void
    {
        // « auto_confirm_orders » (ancien réglage, toujours accepté par l'API) suit le mode, et inversement
        static::saving(function (Company $company) {
            if ($company->isDirty('validation_mode')) {
                $company->auto_confirm_orders = $company->validation_mode !== self::VALIDATION_MANUAL;
            } elseif ($company->isDirty('auto_confirm_orders')) {
                $company->validation_mode = ! $company->auto_confirm_orders ? self::VALIDATION_MANUAL
                    : ($company->validation_mode === self::VALIDATION_RULES ? self::VALIDATION_RULES : self::VALIDATION_AUTO);
            }
        });

        // Annuaire : une fiche modifiée (nom, présentation, inscriptions, retrait) y apparaît aussitôt
        static::saved(function (Company $company) {
            if ($company->directory_listed || $company->wasChanged('directory_listed')) {
                Directory::forget();
            }
        });
    }

    /** Les courses sont-elles validées dès leur enregistrement ? */
    public function validatesAutomatically(): bool
    {
        return in_array($this->validation_mode ?? self::VALIDATION_MANUAL, [self::VALIDATION_AUTO, self::VALIDATION_RULES], true);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === CompanyStatus::Active;
    }

    /**
     * Lien vers une page de l'entreprise : son adresse sur la plateforme, sinon APP_URL.
     */
    /**
     * WhatsApp › Messages automatiques : ce modèle part-il ? Interrupteur rangé par nom de modèle ; absent, il part.
     * (Les étapes des e-commerçants et quelques messages gardent leur propre réglage : voir AutomaticMessages.)
     */
    public function messageOn(WhatsAppTemplate $template): bool
    {
        return (bool) ($this->message_settings[$template->value] ?? true);
    }

    /** Message WhatsApp (ou notification sur le téléphone) à l'e-commerçant pour cette étape, choix de l'agence */
    public function merchantWantsByDefault(NotificationEvent $event): bool
    {
        return (bool) ($this->merchant_whatsapp_events[$event->value] ?? $event->enabledByDefault());
    }

    public function url(string $path = ''): string
    {
        return Tenancy::baseUrl($this).($path === '' ? '' : '/'.ltrim($path, '/'));
    }

    /**
     * Lien d'invitation sur Jibiat Marchand : l'e-commerçant qui s'inscrit par ce lien est parrainé par l'entreprise
     * (mois d'essai en plus pour lui, entreprise déjà connectée à sa boutique), qu'elle figure ou non dans l'annuaire.
     */
    public function jibiatMarchandInviteUrl(): string
    {
        return app(MarchandLink::class)->url().'/creer-ma-boutique?partenaire='.rawurlencode((string) $this->slug);
    }

    /**
     * Lien court de la même invitation, sur l'adresse de l'entreprise : facile à dicter, il renvoie vers Jibiat Marchand.
     */
    public function jibiatMarchandShortInviteUrl(): string
    {
        return $this->url('/inviter');
    }

    /**
     * Adresse de l'entreprise (sous-domaine) : minuscules, chiffres et tirets, 3 à 40
     * caractères, ni réservée (www, admin…) ni déjà prise.
     *
     * @return list<mixed>
     */
    public static function slugRules(?self $ignore = null): array
    {
        return [
            'string', 'min:3', 'max:40', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
            Rule::notIn(config('platform.reserved_subdomains')),
            Rule::unique('companies', 'slug')->ignore($ignore),
        ];
    }

    /**
     * Adresse libre proposée à partir du nom (« Rapide Express » → rapide-express).
     */
    public static function freeSlug(string $name): string
    {
        $base = trim(substr(Str::slug($name), 0, 36), '-');
        $base = strlen($base) >= 3 && ! in_array($base, config('platform.reserved_subdomains'), true) ? $base : 'entreprise';
        $slug = $base;
        for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Fonctionnalité disponible pour l'entreprise : interrupteur général, exception de la console, puis la formule
     * (sans formule : tout ; à la course livrée : selon le Pro). Voir Features.
     */
    public function hasFeature(PlatformFeature $feature): bool
    {
        return app(Features::class)->allows($this, $feature);
    }

    public function hasAnyFeature(PlatformFeature ...$features): bool
    {
        return collect($features)->contains(fn (PlatformFeature $f) => $this->hasFeature($f));
    }

    /** Inscription en ligne des marchands : ouverte par l'entreprise, et permise par Jibiat */
    public function merchantSignupOpen(): bool
    {
        return (bool) $this->merchant_signup && $this->hasFeature(PlatformFeature::MerchantSignup);
    }

    /**
     * Formulaire d'inscription sur l'espace e-commerçant de l'entreprise : il faut aussi cet espace. Sans lui,
     * merchantSignupOpen() ne dit plus que si un e-commerçant venu de Jibiat Marchand est accepté sans validation.
     */
    public function merchantSignupFormOpen(): bool
    {
        return $this->merchantSignupOpen() && $this->hasFeature(PlatformFeature::MerchantSpace);
    }

    /**
     * Facturée à la course livrée (travail manuel gratuit, Pro payé d'avance en packs de courses) plutôt qu'à
     * l'abonnement.
     */
    public function isPerDelivery(): bool
    {
        return $this->billing_mode === DeliveryBilling::DELIVERY;
    }

    /**
     * Modules disponibles pour l'entreprise (les fonctionnalités de base et sur autorisation n'en font pas partie).
     *
     * @return list<string>
     */
    public function features(): array
    {
        return array_values(array_map(
            fn (PlatformFeature $f) => $f->value,
            array_filter(PlatformFeature::modules(), fn (PlatformFeature $f) => $this->hasFeature($f)),
        ));
    }

    /**
     * Sans formule et invitée à choisir la sienne (« Mon abonnement ») : plus de nouvelles courses d'ici là.
     * Sans formule et sans cette invitation : illimité.
     */
    public function awaitsPlan(): bool
    {
        return ! $this->isPerDelivery() && $this->plan_id === null && (bool) $this->must_choose_plan;
    }

    public function onTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->toDateString() >= now($this->timezone)->toDateString();
    }

    public function merchants(): HasMany
    {
        return $this->hasMany(Merchant::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function courierRules(): HasMany
    {
        return $this->hasMany(CourierRule::class);
    }

    public function couriers(): HasMany
    {
        return $this->hasMany(Courier::class);
    }
}

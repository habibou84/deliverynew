<?php

namespace App\Http\Resources\V1;

use App\Enums\PlatformFeature;
use App\Models\Company;
use App\Models\PremiumLevel;
use App\Models\WhatsAppAccount;
use App\Services\Payments\DoorPayments;
use App\Services\Platform\Billing;
use App\Services\Platform\DeliveryBilling;
use App\Services\Platform\Features;
use App\Services\Premium\PremiumCards;
use App\Support\Branding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Company
 */
class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'auto_confirm_orders' => $this->auto_confirm_orders,
            'validation_mode' => $this->validation_mode,
            'merchant_edit_approval' => $this->merchant_edit_approval ?? 'price',
            'relay_required' => (bool) ($this->relay_required ?? true),
            // Relais entre livreurs coupés : pas d'écran Relais, le livreur qui livre part sans relais
            // Espace e-commerçant de l'entreprise ouvert ; sinon ses e-commerçants passent par Jibiat Marchand
            'merchant_space' => $this->resource->hasFeature(PlatformFeature::MerchantSpace),
            'jibiat_marchand_url' => $this->resource->jibiatMarchandInviteUrl(),
            // Lien court de la même invitation (bouton « Inviter un e-commerçant »)
            'jibiat_marchand_short_url' => $this->resource->jibiatMarchandShortInviteUrl(),
            'relays_enabled' => (bool) ($this->relays_enabled ?? true) && $this->resource->hasFeature(PlatformFeature::Relays),
            'default_max_attempts' => $this->default_max_attempts,
            'require_delivery_code' => $this->require_delivery_code,
            'offline_courier_actions' => $this->offline_courier_actions,
            'return_confirmation' => (bool) $this->return_confirmation,
            // Dépôt des colis en libre-service (borne du dépôt)
            'parcel_self_drop' => (bool) $this->parcel_self_drop,
            'return_fee_percent' => $this->return_fee_percent,
            'field_alert_reminder_minutes' => $this->field_alert_reminder_minutes,
            'parcel_hold_alert_hours' => $this->parcel_hold_alert_hours,
            'cash_alert_hours' => $this->cash_alert_hours,
            'cash_alert_amount' => $this->cash_alert_amount,
            'cash_alert_courier' => $this->cash_alert_courier,
            'cash_close_reminder_at' => $this->cash_close_reminder_at ? substr((string) $this->cash_close_reminder_at, 0, 5) : null,
            'cash_close_summary' => $this->cash_close_summary,
            'pickup_mission_custody' => $this->pickup_mission_custody ?? 'choose',
            'depot_closes_at' => $this->depot_closes_at,
            'pickup_assign_alert_minutes' => $this->pickup_assign_alert_minutes,
            'daily_cutoff_time' => $this->daily_cutoff_time,
            'delivery_assign_alert_minutes' => $this->delivery_assign_alert_minutes,
            'auto_pickup' => $this->auto_pickup ?? 'off',
            'mission_acceptance' => $this->mission_acceptance ?? 'choose',
            'unreachable_minutes' => $this->unreachable_minutes ?? 20,
            'late_pickup_alert_minutes' => $this->late_pickup_alert_minutes ?? 60,
            'reschedule_evening' => (bool) $this->reschedule_evening,
            'reschedule_evening_time' => $this->reschedule_evening_time ?? '18:00',
            'reschedule_channel' => $this->reschedule_channel ?? 'app_first',
            'reschedule_no_answer' => $this->reschedule_no_answer ?? 'remind',
            'wave_door_link' => $this->wave_door_link,
            'orange_door_number' => $this->orange_door_number,
            'orange_door_fee_percent' => (float) $this->orange_door_fee_percent,
            'door_payment_methods' => app(DoorPayments::class)->methods($this->resource),
            'wave_gateway' => app(DoorPayments::class)->gateway($this->resource),
            // Paiement Wave à la porte proposé au livreur (lien renseigné et module compris)
            'door_payment' => app(DoorPayments::class)->enabled($this->resource),
            'payment_ask' => (bool) $this->payment_ask,
            'payment_ask_time' => substr((string) ($this->payment_ask_time ?? '08:00'), 0, 5),
            'courier_available_alert' => (bool) ($this->courier_available_alert ?? true),
            'directory_listed' => (bool) $this->directory_listed,
            // Reprise de l'ancienne application : rubrique « Adresses de l'ancienne application » visible
            'uses_legacy' => $this->resource->usesLegacy(),
            'directory_pitch' => $this->directory_pitch,
            // Lien à envoyer aux e-commerçants : un mois d'essai en plus, et l'entreprise est connectée dès leur inscription
            'jibiat_marchand_invite_url' => $this->resource->jibiatMarchandInviteUrl(),
            'automation_paused_at' => $this->automation_paused_at,
            'auto_delivery' => $this->auto_delivery ?? 'off',
            'auto_delivery_max_cod' => $this->auto_delivery_max_cod,
            'same_courier_delivery' => (bool) $this->same_courier_delivery,
            'return_trips' => $this->return_trips ?? 'off',
            'return_trips_remaining' => $this->return_trips_remaining ?? 2,
            'return_trips_min_parcels' => $this->return_trips_min_parcels ?? 2,
            'return_trips_max_parcels' => $this->return_trips_max_parcels,
            'cutoff_by_day' => (object) ($this->cutoff_by_day ?? []),
            'day_advice' => $this->resource->dayAdvice(),
            'tagline' => $this->tagline,
            'merchant_signup' => $this->merchant_signup,
            'merchant_signup_verify' => $this->merchant_signup_verify,
            'weekly_report' => $this->weekly_report,
            'logo_url' => Branding::logoUrl($this->resource),
            'status' => $this->status,
            // Formule : modules disponibles (menus et pages de l'application)
            'features' => $this->resource->features(),
            // Programme Premium : ouvert par la console, ou niveaux déjà créés par l'entreprise (à gérer encore)
            'premium_program' => app(PremiumCards::class)->settings()['enabled'] || PremiumLevel::forCompany($this->resource->id)->exists(),
            'plan' => $this->whenLoaded('plan', fn () => $this->plan ? ['id' => $this->plan->id, 'name' => $this->plan->name] : null),
            // Facturation : abonnement (formule) ou à la course livrée (gratuit + Pro en packs de courses)
            'billing_mode' => $this->billing_mode ?: 'subscription',
            // À la course livrée, pour l'équipe de l'entreprise : solde du Pro, modules qui en dépendent, message d'accueil
            'pro' => $this->when(
                $this->resource->isPerDelivery() && $request->user() !== null && $request->user()->company_id === $this->id && $request->user()->merchant_id === null,
                fn () => app(DeliveryBilling::class)->glance($this->resource, $request->user()),
            ),
            // À l'abonnement, pour l'équipe de l'entreprise : modules « PRO » (formules payantes) et la formule qui les a
            'plan_pro' => $this->when(
                ! $this->resource->isPerDelivery() && $this->plan_id !== null && $request->user() !== null && $request->user()->company_id === $this->id && $request->user()->merchant_id === null,
                fn () => app(Features::class)->planPro($this->resource),
            ),
            // Sans formule : en illimité (false) ou invitée à choisir la sienne (true)
            'must_choose_plan' => $this->resource->awaitsPlan(),
            'trial_ends_at' => $this->trial_ends_at?->toDateString(),
            // Facture impayée (bandeau du back-office) : seulement pour qui gère l'abonnement
            'billing_state' => $this->when(
                ($this->plan_id !== null || $this->resource->awaitsPlan()) && (bool) $request->user()?->can('settings.manage') && ! $request->user()->isSuperAdmin(),
                fn () => app(Billing::class)->state($this->resource)['state'],
            ),
            // Mode sans carte du numéro WhatsApp de l'agence (bandeau du back-office) : pour qui gère les réglages
            'whatsapp_without_card' => $this->when(
                (bool) $request->user()?->can('settings.manage') && ! $request->user()->isSuperAdmin(),
                fn () => (bool) WhatsAppAccount::forCompanyId($this->resource->id)?->withoutCard(),
            ),
            'users_count' => $this->whenCounted('users'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

<?php

namespace App\Services\Platform;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\CourierCount;
use App\Models\Plan;
use App\Models\PlatformCredit;
use App\Models\PlatformInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Abonnement d'une entreprise à la plateforme : formule, essai, consommation de la période de facturation
 * (courses prises en charge, livreurs) et limites.
 */
class Subscription
{
    public function __construct(private readonly Billing $billing) {}

    /**
     * Courses prises en charge (ramassées ou préparées à l'entrepôt) dans la période de facturation en cours.
     */
    public function ordersThisPeriod(Company $company): int
    {
        $current = Billing::currentPeriod($company);

        return Billing::takenInCharge($company, $current['start'], $current['end']->addDay());
    }

    /**
     * Livreurs actifs (comptes non suspendus).
     */
    public function activeCouriers(Company $company): int
    {
        return User::query()->where('company_id', $company->id)
            ->where('status', UserStatus::Active->value)
            ->role(Role::Courier->value)
            ->count();
    }

    /**
     * Refuse un livreur actif de plus quand la formule et les livreurs en plus achetés sont au maximum.
     *
     * @throws ValidationException
     */
    public function ensureCourierRoom(Company $company, string $field = 'role'): void
    {
        $plan = $company->loadMissing('plan')->plan;
        // À la course livrée : pas de limite de livreurs
        $max = $company->isPerDelivery() ? null : $plan?->max_couriers;
        if ($max === null) {
            return;
        }
        $room = $max + ($plan->allowsExtraCouriers() ? (int) $company->extra_couriers : 0);

        if ($this->activeCouriers($company) >= $room) {
            throw ValidationException::withMessages([
                $field => $plan->allowsExtraCouriers()
                    ? "Vous avez {$room} livreur(s) actif(s) possible(s) : achetez un livreur en plus dans « Mon abonnement », ou suspendez un livreur."
                    : "Votre formule « {$company->plan->name} » permet {$max} livreur(s) actif(s) : suspendez un livreur ou passez à une formule supérieure.",
            ]);
        }
    }

    /**
     * Relève le nombre de livreurs actifs du jour (le plus grand de la journée est gardé).
     */
    public function recordCouriers(Company $company): void
    {
        $day = CarbonImmutable::now($company->timezone)->toDateString();
        $count = $this->activeCouriers($company);
        $row = CourierCount::query()->firstOrNew(['company_id' => $company->id, 'day' => $day]);
        if (! $row->exists || $count > $row->couriers) {
            $row->couriers = $count;
            $row->save();
        }
    }

    /**
     * État de l'abonnement, pour la console et la page « Mon abonnement ».
     *
     * @return array<string, mixed>
     */
    public function summary(Company $company): array
    {
        $plan = $company->loadMissing('plan')->plan;
        $current = Billing::currentPeriod($company);
        $weekly = $current['cycle'] === PlatformInvoice::WEEKLY;
        $orders = $this->ordersThisPeriod($company);
        $included = $plan ? ($weekly ? $plan->weeklyIncludedOrders() : $plan->included_orders) : null;
        $base = $plan ? ($weekly ? $plan->weeklyPrice() : $plan->price_monthly) : 0;
        $overageOrders = $plan && $included !== null ? max(0, $orders - $included) : 0;
        $overageAmount = $overageOrders * ($plan?->overage_per_order ?? 0);
        // Formule à la livraison : part des courses déjà prises en charge dans la période
        $deliveries = null;
        if ($plan?->isPercent()) {
            $deliveries = $this->billing->amounts($plan, $company, $current['start'], $current['end']->addDay(), $weekly ? 12 / 52 : 1.0, $current['cycle']);
            [$base, $included, $overageOrders, $overageAmount] = [0, null, 0, 0];
        }
        // Livreurs en plus de la formule depuis le début de la période
        $extra = $plan ? $this->billing->extraCouriers($plan, $company, $current['start'], CarbonImmutable::now($company->timezone)->startOfDay(), $current['cycle'], Billing::isRolling($current['period']) ? Billing::MONTH_DAYS : 0) : ['days' => 0, 'amount' => 0];
        // Options « Applications à votre nom » de la période entière
        $apps = $plan ? app(AppOptions::class)->billable($company, $plan, $current['start'], $current['end'], $current['cycle'], Billing::isRolling($current['period']) ? Billing::MONTH_DAYS : 0) : ['amount' => 0];
        $couriers = $this->activeCouriers($company);
        $from = $company->billing_cycle_from;

        return [
            'plan' => $plan ? [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'price_monthly' => $plan->price_monthly,
                'price_weekly' => $plan->weeklyPrice(),
                'included_orders' => $plan->included_orders,
                'included_orders_weekly' => $plan->weeklyIncludedOrders(),
                'overage_per_order' => $plan->overage_per_order,
                'max_couriers' => $plan->max_couriers,
                'extra_courier_price' => $plan->allowsExtraCouriers() ? $plan->extra_courier_price : null,
                'pricing' => $plan->pricing ?: Plan::FLAT,
                // Formule gratuite (0 F, courses incluses = limite) ; formule par défaut des nouvelles entreprises
                'is_free' => $plan->isFree(),
                'is_default' => (bool) $plan->is_default,
                'percent_rate' => $plan->percent_rate,
                'percent_min' => (int) $plan->percent_min,
                'percent_max' => $plan->percent_max,
                'volume_threshold' => $plan->volume_threshold,
                'volume_rate' => $plan->volume_rate,
                'cap_amount' => $plan->cap_amount,
                'cap_amount_weekly' => $plan->cap_amount !== null ? (int) round($plan->cap_amount * 12 / 52) : null,
                'min_invoice' => $plan->min_invoice,
            ] : null,
            // Crédit chez Jibiat : part des lives payés en ligne par ses e-commerçants, déduite des prochaines factures
            'live_credit' => [
                'balance' => PlatformCredit::balance($company->id),
                'lines' => PlatformCredit::query()->where('company_id', $company->id)->latest('id')->limit(10)
                    ->get(['amount', 'label', 'created_at'])->map(fn (PlatformCredit $c) => ['amount' => $c->amount, 'label' => $c->label, 'date' => $c->created_at->toDateString()])->all(),
            ],
            // Mode de facturation : abonnement (formule ci-dessus) ou à la course livrée (solde de courses Pro)
            'billing_mode' => $company->billing_mode ?: DeliveryBilling::SUBSCRIPTION,
            'pro' => $company->isPerDelivery() ? app(DeliveryBilling::class)->state($company) : null,
            // Sans formule : en illimité, ou invitée à choisir la sienne
            'must_choose_plan' => $company->awaitsPlan(),
            'trial_ends_at' => $company->trial_ends_at?->toDateString(),
            'on_trial' => $company->onTrial(),
            'month' => CarbonImmutable::now($company->timezone)->format('Y-m'),
            // Rythme de facturation : celui de la période en cours, et le prochain s'il change
            'billing_period' => [
                'cycle' => $current['cycle'],
                'period_start' => $current['start']->toDateString(),
                'period_end' => $current['end']->toDateString(),
                'next_cycle' => $from !== null && $from->toDateString() > CarbonImmutable::now($company->timezone)->toDateString() ? $company->billing_cycle : null,
                'next_cycle_from' => $from?->toDateString(),
            ],
            'usage' => [
                'orders' => $orders,
                'included_orders' => $included,
                'overage_orders' => $overageOrders,
                'couriers' => $couriers,
                'max_couriers' => $plan?->max_couriers,
                'extra_couriers' => $plan?->max_couriers !== null ? max(0, $couriers - $plan->max_couriers) : 0,
                'extra_courier_days' => $extra['days'],
            ],
            // Montant estimé de la période (forfait + dépassement, ou part des courses) ; rien pendant l'essai
            'estimate' => [
                'base' => $base,
                'overage' => $overageAmount,
                'deliveries' => $deliveries['deliveries_amount'] ?? 0,
                'cap_applied' => $deliveries['cap_applied'] ?? false,
                'extra_couriers' => $extra['amount'],
                'app_options' => $apps['amount'],
                'total' => $company->onTrial() ? 0 : $base + $overageAmount + ($deliveries['deliveries_amount'] ?? 0) + $extra['amount'] + $apps['amount'],
            ],
            // Prix de chaque formule sur les 30 derniers jours, pour comparer
            'comparison' => $this->billing->comparison($company),
            // source : plan, pro, unlimited, ou décision de Jibiat (offered jusqu'à until, cut, switch)
            'features' => array_map(function (PlatformFeature $f) use ($company) {
                $state = app(Features::class)->state($company, $f);

                return [
                    'key' => $f->value,
                    'label' => $f->label(),
                    'description' => $f->description(),
                    'included' => $state['on'],
                    'source' => $state['source'],
                    'until' => $state['until'],
                ];
                // Le détail d'un module n'est listé que s'il s'en écarte (ex. chemin retour retiré, Orange Money offert)
            }, array_values(array_filter(PlatformFeature::modules(), fn (PlatformFeature $f) => $f->parent() === null
                || $company->hasFeature($f) !== $company->hasFeature($f->parent())))),
            // Applications à votre nom : incluses, en option ou non disponibles, et l'option demandée
            'apps' => app(AppOptions::class)->state($company),
            // Fonctionnalités que la formule propose en option payante
            'options' => app(AppOptions::class)->featureState($company),
        ];
    }
}

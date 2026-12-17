<?php

namespace App\Services\Platform;

use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AiRecharge;
use App\Models\Company;
use App\Models\CourierCount;
use App\Models\LiveCharge;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PlatformCredit;
use App\Models\PlatformInvoice;
use App\Models\PlatformPayment;
use App\Models\PlatformWavePayment;
use App\Models\PremiumCard;
use App\Models\User;
use App\Notifications\PlatformBillingNotice;
use App\Services\Ai\JibiatAi;
use App\Services\Live\LiveStudio;
use App\Services\Premium\PremiumCards;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Facturation des entreprises par la plateforme, tout prépayé.
 *
 * Abonnement : une période dure 30 jours (7 au rythme de la semaine) à partir du jour où la formule est payée ou
 * commence (payée le 17/12 : jusqu'au 15/01 compris), puis la suivante enchaîne sans trou, même payée en retard. Sa
 * facture est émise avant qu'elle commence (prepare), à payer au premier jour : forfait entier, livreurs en plus
 * achetés, options. Les courses au-delà de la formule se paient d'avance en packs ; sans pack, plus de nouvelles
 * courses jusqu'à la période suivante. Les anciennes périodes (mois civil AAAA-MM, semaine AAAA-Wss) restent lisibles.
 *
 * Achats payés tout de suite (purchase) : livreur en plus (seul achat au prorata des jours restants de la période en
 * cours, puis repris en entier à chaque renouvellement), pack de courses, pack de points Jibiat IA. Pris en compte dès le paiement validé.
 *
 * Après coup (generate) : seulement ce qui n'a pas été payé d'avance, c'est-à-dire la période en cours au passage au
 * prépayé et la formule « À la livraison » (pourcentage de chaque course, retirée des nouvelles inscriptions).
 *
 * À la course livrée (DeliveryBilling) : rien de tout cela, seulement des packs de courses Pro achetés ici (purchase).
 *
 * Abonnement impayé : à l'échéance, rappel et bandeau ; 3 jours après, plus de nouvelles courses (« restricted »),
 * tout le reste restant consultable. Tout redevient normal dès que la facture est payée.
 */
class Billing
{
    public const OK = 'ok';

    public const DUE = 'due';

    public const WARNING = 'warning';

    public const RESTRICTED = 'restricted';

    /** Sans formule, invitée à choisir la sienne : plus de nouvelles courses d'ici là */
    public const CHOOSE = 'choose';

    /** Durée d'une période au mois : 30 jours à partir du jour payé */
    public const MONTH_DAYS = 30;

    /** Durée d'une période à la semaine */
    public const WEEK_DAYS = 7;

    /**
     * Factures de la période de toutes les entreprises actives qui ont une formule : un mois (AAAA-MM) pour celles
     * facturées au mois, une semaine (AAAA-Wss, du lundi au dimanche) pour celles facturées à la semaine.
     *
     * @return Collection<int, PlatformInvoice> factures créées
     */
    public function generate(string $period): Collection
    {
        return Company::query()->whereNotNull('plan_id')->where('billing_mode', DeliveryBilling::SUBSCRIPTION)->where('status', CompanyStatus::Active->value)->with('plan')->orderBy('id')->get()
            ->map(fn (Company $company) => $this->invoiceFor($company, $period))
            ->filter(fn (?PlatformInvoice $invoice) => $invoice?->wasRecentlyCreated)
            ->values();
    }

    /**
     * Facture du mois (AAAA-MM) d'une entreprise.
     */
    public function invoiceMonth(Company $company, string $period): ?PlatformInvoice
    {
        return $this->invoiceFor($company, $period);
    }

    /**
     * Facture d'une période (mois AAAA-MM ou semaine AAAA-Wss) d'une entreprise ; existante si déjà faite, null si
     * rien à facturer (pas de formule, période facturée sur l'autre rythme, en essai ou avant la création, montant nul).
     */
    public function invoiceFor(Company $company, string $period, bool $prepaid = false, ?CarbonImmutable $from = null): ?PlatformInvoice
    {
        if ($existing = PlatformInvoice::query()->subscriptions()->where('company_id', $company->id)->where('period', $period)->first()) {
            return $existing;
        }

        $plan = $company->loadMissing('plan')->plan;
        // À la course livrée : pas de facture de période
        if ($plan === null || $company->isPerDelivery() || ($prepaid && $plan->isPercent())) {
            return null;
        }

        $tz = $company->timezone;
        if (self::isRolling($period)) {
            // Période glissante : ses bornes viennent de l'entreprise (début, essai, factures précédentes)
            $bounds = self::currentPeriod($company, CarbonImmutable::parse($period, $tz));
            if ($bounds['period'] !== $period) {
                return null;
            }
            [$cycle, $periodStart, $periodEnd] = [$bounds['cycle'], $bounds['start'], $bounds['end']];
        } else {
            [$cycle, $periodStart, $periodEnd] = self::bounds($period, $tz);
        }
        $rolling = self::isRolling($period);
        $range = $this->billedDays($company, $cycle, $periodStart, $periodEnd);
        if ($range === null) {
            return null;
        }
        [$start, $end] = $range;
        // Pas avant ce jour (période en cours facturée en route)
        if ($from !== null && $from->gt($start)) {
            if ($from->gt($end)) {
                return null;
            }
            $start = $from->startOfDay();
        }

        $days = (int) $start->diffInDays($end) + 1;
        // Part de la période facturée : jours sur 7 (semaine), sur 30 (période glissante) ou sur les jours du mois
        // civil ; les montants du mois sont ramenés à la semaine (12 mois = 52 semaines)
        $monthDays = $rolling ? self::MONTH_DAYS : $periodStart->daysInMonth;
        $share = $cycle === PlatformInvoice::WEEKLY ? $days / 7 * 12 / 52 : $days / $monthDays;
        // Payé d'avance : forfait et livreurs en plus achetés, sans courses en plus (vendues en packs) ; après coup :
        // courses prises en charge et livreurs en plus relevés chaque jour
        $amounts = $prepaid ? $this->prepaidAmounts($plan, $share, $cycle) : $this->amounts($plan, $company, $start, $end->addDay(), $share, $cycle);
        $extra = $prepaid ? $this->prepaidCouriers($plan, $company, $days, $monthDays, $cycle) : $this->extraCouriers($plan, $company, $start, $end, $cycle);
        // Cartes Membre Premium payées par l'entreprise, offertes jusqu'à la fin de la période
        $premium = app(PremiumCards::class)->billable($company, $end->addDay());
        // Options « Applications à votre nom » actives sur la période
        $apps = app(AppOptions::class)->billable($company, $plan, $start, $end, $cycle, $rolling ? self::MONTH_DAYS : 0);
        // Jibiat IA : abonnement, courses au-delà du volume, recharges
        $ai = app(JibiatAi::class)->billable($company, $start, $end, $cycle, $rolling ? self::MONTH_DAYS : 0);
        // Outil live : part de Jibiat sur les lives, forfaits et fiches des e-commerçants
        $live = app(LiveStudio::class)->billable($company, $end);

        // Petites factures précédentes reportées sur celle-ci
        $carried = PlatformInvoice::query()->where('company_id', $company->id)->where('status', PlatformInvoice::CARRIED)->whereNull('carried_into_id')->get();
        $carriedAmount = (int) $carried->sum('total');
        $total = $amounts['base'] + $amounts['overage_amount'] + $amounts['deliveries_amount'] + $extra['amount'] + $premium['amount'] + $apps['amount'] + $ai['amount'] + $live['amount'] + $carriedAmount;

        if ($total <= 0) {
            return null;
        }
        // Trop petite pour une facture à part : reportée sur la suivante
        $isCarried = ! $prepaid && $plan->min_invoice !== null && $total < $plan->min_invoice;
        // Crédit de l'agence (sa part des paiements en ligne de ses e-commerçants) : déduit de la facture, le reste
        // est reporté sur les suivantes
        $credit = $isCarried ? 0 : min($total, max(0, PlatformCredit::balance($company->id)));
        $total -= $credit;

        $invoice = DB::transaction(function () use ($company, $period, $cycle, $start, $end, $plan, $amounts, $extra, $premium, $apps, $ai, $live, $carried, $carriedAmount, $total, $isCarried, $tz, $credit, $prepaid) {
            $today = CarbonImmutable::now($tz);
            $dueDays = (int) config($cycle === PlatformInvoice::WEEKLY ? 'platform.billing.weekly_due_days' : 'platform.billing.due_days');
            // Payé d'avance : à payer au premier jour de la période
            $due = $prepaid ? max($start, $today->startOfDay()) : $today->addDays($dueDays);

            $invoice = PlatformInvoice::create([
                'company_id' => $company->id,
                'number' => $this->nextNumber($period),
                'period' => $period,
                'cycle' => $cycle,
                'pricing' => $plan->pricing ?: Plan::FLAT,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'plan_name' => $plan->name,
                'base_amount' => $amounts['base'],
                'included_orders' => $amounts['included'],
                'orders_count' => $amounts['orders'],
                'overage_orders' => $amounts['overage_orders'],
                'overage_per_order' => $plan->isPercent() ? 0 : $plan->overage_per_order,
                'overage_amount' => $amounts['overage_amount'],
                'deliveries_amount' => $amounts['deliveries_amount'],
                'cap_applied' => $amounts['cap_applied'],
                'extra_courier_days' => $extra['days'],
                'extra_courier_price' => $extra['days'] > 0 ? $extra['price'] : 0,
                'extra_couriers_amount' => $extra['amount'],
                'premium_cards_count' => $premium['count'],
                'premium_cards_amount' => $premium['amount'],
                'app_options_amount' => $apps['amount'],
                'app_options' => $apps['lines'] ?: null,
                'ai_amount' => $ai['amount'],
                'ai_lines' => $ai['lines'] ?: null,
                'live_amount' => $live['amount'],
                'live_lines' => $live['lines'] ?: null,
                'carried_amount' => $carriedAmount,
                'credit_amount' => $credit,
                'total' => $total,
                // Entièrement couverte par le crédit : rien à payer
                'status' => $isCarried ? PlatformInvoice::CARRIED : ($total === 0 ? PlatformInvoice::PAID : PlatformInvoice::OPEN),
                'paid_at' => ! $isCarried && $total === 0 ? $today : null,
                'issued_at' => $today->toDateString(),
                'due_at' => $due->toDateString(),
                'last_reminder' => 'issued',
                'kind' => PlatformInvoice::SUBSCRIPTION,
                'prepaid' => $prepaid,
            ]);
            if ($premium['ids'] !== []) {
                PremiumCard::forCompany($company->id)->whereKey($premium['ids'])->update(['platform_invoice_id' => $invoice->id]);
            }
            if ($ai['recharge_ids'] !== []) {
                AiRecharge::query()->whereKey($ai['recharge_ids'])->update(['platform_invoice_id' => $invoice->id]);
            }
            if ($live['ids'] !== []) {
                LiveCharge::forCompany($company->id)->whereKey($live['ids'])->update(['platform_invoice_id' => $invoice->id]);
            }
            if ($credit > 0) {
                PlatformCredit::create([
                    'company_id' => $company->id,
                    'amount' => -$credit,
                    'reason' => PlatformCredit::APPLIED,
                    'label' => 'Déduit de la facture '.$invoice->number,
                    'platform_invoice_id' => $invoice->id,
                ]);
            }
            if ($carried->isNotEmpty()) {
                PlatformInvoice::query()->whereKey($carried->modelKeys())->update(['carried_into_id' => $invoice->id]);
            }

            return $invoice;
        });

        if (! $isCarried) {
            $this->notify($company, $invoice, 'issued');
        }

        return $invoice;
    }

    /**
     * Montants d'une période pour une formule : forfait et courses en plus, ou part de chaque course prise en charge
     * (pourcentage des frais de livraison, taux plus bas au-delà du volume, plafond). $share ramène les montants du
     * mois à la période.
     *
     * @return array{base: int, included: ?int, orders: int, overage_orders: int, overage_amount: int, deliveries_amount: int, cap_applied: bool}
     */
    public function amounts(Plan $plan, Company $company, CarbonImmutable $from, CarbonImmutable $to, float $share, string $cycle = PlatformInvoice::MONTHLY): array
    {
        if (! $plan->isPercent()) {
            $base = (int) round(($cycle === PlatformInvoice::WEEKLY ? $plan->weeklyPrice() / (12 / 52) : $plan->price_monthly) * $share);
            $included = $plan->included_orders === null ? null : (int) floor($plan->included_orders * $share);
            $orders = self::takenInCharge($company, $from, $to);
            $overage = $included === null ? 0 : max(0, $orders - $included);

            return ['base' => $base, 'included' => $included, 'orders' => $orders, 'overage_orders' => $overage,
                'overage_amount' => $overage * $plan->overage_per_order, 'deliveries_amount' => 0, 'cap_applied' => false];
        }

        // Courses dans l'ordre de prise en charge : les premières au taux normal, au-delà du volume au taux réduit
        $fees = self::takenInChargeQuery($company, $from, $to)
            ->orderByRaw('COALESCE(picked_up_at, prepared_at)')->orderBy('id')
            ->get(['delivery_fee', 'surcharges_total'])
            ->map(fn (Order $o) => (int) $o->delivery_fee + (int) $o->surcharges_total);
        $threshold = $plan->volume_threshold !== null && $plan->volume_rate !== null ? (int) floor($plan->volume_threshold * $share) : null;
        $amount = 0;
        foreach ($fees->values() as $i => $fee) {
            $amount += $plan->chargeFor($fee, $threshold !== null && $i >= $threshold ? $plan->volume_rate : (int) $plan->percent_rate);
        }
        $cap = $plan->cap_amount !== null ? (int) round($plan->cap_amount * $share) : null;
        $capped = $cap !== null && $amount > $cap;

        return ['base' => 0, 'included' => null, 'orders' => $fees->count(), 'overage_orders' => 0,
            'overage_amount' => 0, 'deliveries_amount' => $capped ? $cap : $amount, 'cap_applied' => $capped];
    }

    /**
     * Livreurs en plus de la formule du premier au dernier jour (compris) : chaque jour, les livreurs actifs au-delà
     * de la limite, au prix du mois ramené au jour (jours du mois, ou semaine sur la base de 12 mois = 52 semaines).
     *
     * @return array{days: int, price: int, amount: int}
     */
    public function extraCouriers(Plan $plan, Company $company, CarbonImmutable $first, CarbonImmutable $last, string $cycle = PlatformInvoice::MONTHLY, int $monthDays = 0): array
    {
        if (! $plan->allowsExtraCouriers()) {
            return ['days' => 0, 'price' => 0, 'amount' => 0];
        }
        $days = (int) CourierCount::query()->where('company_id', $company->id)
            ->whereBetween('day', [$first->toDateString(), $last->toDateString()])
            ->where('couriers', '>', $plan->max_couriers)
            ->sum(DB::raw('couriers - '.(int) $plan->max_couriers));
        $perDay = $cycle === PlatformInvoice::WEEKLY ? $plan->extra_courier_price * 12 / 52 / 7 : $plan->extra_courier_price / ($monthDays ?: $first->daysInMonth);

        return ['days' => $days, 'price' => (int) $plan->extra_courier_price, 'amount' => (int) round($days * $perDay)];
    }

    /**
     * Payé d'avance : forfait de la période (entier, sauf période raccourcie : fin d'essai, changement de rythme),
     * courses comprises ; pas de courses en plus.
     *
     * @return array{base: int, included: ?int, orders: int, overage_orders: int, overage_amount: int, deliveries_amount: int, cap_applied: bool}
     */
    private function prepaidAmounts(Plan $plan, float $share, string $cycle): array
    {
        $base = (int) round(($cycle === PlatformInvoice::WEEKLY ? $plan->weeklyPrice() / (12 / 52) : $plan->price_monthly) * $share);

        return ['base' => $base, 'included' => $plan->included_orders === null ? null : (int) floor($plan->included_orders * $share),
            'orders' => 0, 'overage_orders' => 0, 'overage_amount' => 0, 'deliveries_amount' => 0, 'cap_applied' => false];
    }

    /**
     * Payé d'avance : livreurs en plus achetés par l'entreprise, pour les jours de la période.
     *
     * @return array{days: int, price: int, amount: int}
     */
    private function prepaidCouriers(Plan $plan, Company $company, int $days, int $monthDays, string $cycle): array
    {
        $count = (int) $company->extra_couriers;
        if (! $plan->allowsExtraCouriers() || $count === 0) {
            return ['days' => 0, 'price' => 0, 'amount' => 0];
        }
        $perDay = $cycle === PlatformInvoice::WEEKLY ? $plan->extra_courier_price * 12 / 52 / 7 : $plan->extra_courier_price / $monthDays;

        return ['days' => $count * $days, 'price' => (int) $plan->extra_courier_price, 'amount' => (int) round($count * $days * $perDay)];
    }

    /**
     * Factures d'abonnement payées d'avance : pour chaque entreprise active avec une formule (hors « À la livraison »),
     * la période en cours si elle n'a pas encore de facture (formule attribuée par la console, fin d'essai), à payer
     * tout de suite, et la période suivante (30 ou 7 jours enchaînés) quand elle commence dans les jours de préavis
     * (5 pour un mois, 2 pour une semaine).
     *
     * @return Collection<int, PlatformInvoice> factures créées
     */
    public function prepare(): Collection
    {
        return Company::query()->whereNotNull('plan_id')->where('billing_mode', DeliveryBilling::SUBSCRIPTION)->where('status', CompanyStatus::Active->value)->with('plan')->orderBy('id')->get()
            ->reject(fn (Company $company) => $company->plan->isPercent())
            ->flatMap(function (Company $company) {
                $today = CarbonImmutable::now($company->timezone)->startOfDay();
                $current = self::currentPeriod($company);
                $created = [];
                // Période en cours sans facture : d'avance, sur ses jours restants hors essai
                if (self::isRolling($current['period']) && ! self::periodInvoices($company)->where('period', $current['period'])->exists()) {
                    $created[] = $this->invoiceFor($company, $current['period'], true, $today);
                }
                $next = self::currentPeriod($company, $current['end']->addDay());
                $notice = BillingSettings::get($next['cycle'] === PlatformInvoice::WEEKLY ? 'weekly_notice_days' : 'notice_days');
                if ($today->diffInDays($next['start']) <= $notice) {
                    $created[] = $this->invoiceFor($company, $next['period'], true);
                }

                return array_filter($created, fn (?PlatformInvoice $invoice) => $invoice?->wasRecentlyCreated);
            })
            ->values();
    }

    /**
     * La période en cours a été payée d'avance (facture d'abonnement émise avant) : courses limitées à la formule
     * et aux packs achetés.
     */
    public function currentInvoice(Company $company): ?PlatformInvoice
    {
        return self::periodInvoices($company)->where('period', self::currentPeriod($company)['period'])
            ->orderByRaw('CASE WHEN kind = ? THEN 0 ELSE 1 END', [PlatformInvoice::SUBSCRIPTION])->orderByDesc('id')->first();
    }

    /**
     * Courses de la période en cours : comprises (facture payée d'avance + packs achetés), prises en charge.
     * Null quand rien ne limite (période facturée après coup, courses illimitées, pas de formule).
     *
     * @return array{included: int, packs: int, used: int, left: int}|null
     */
    public function orderQuota(Company $company): ?array
    {
        // Formule gratuite : ses courses incluses sont une limite de la période (courses créées, hors annulées)
        $plan = $company->isPerDelivery() ? null : $company->loadMissing('plan')->plan;
        if ($plan !== null && $plan->isFree()) {
            return $this->freeQuota($company, $plan);
        }
        $invoice = $company->isPerDelivery() ? null : $this->currentInvoice($company);
        if ($invoice === null || ! $invoice->prepaid || $invoice->included_orders === null) {
            return null;
        }
        $current = self::currentPeriod($company);
        $packs = (int) PlatformInvoice::query()->paidPurchases(PlatformInvoice::ORDERS)->where('company_id', $company->id)
            ->where('period', $current['period'])->get()->sum(fn (PlatformInvoice $i) => (int) ($i->purchase['quantity'] ?? 0));
        $used = self::takenInCharge($company, $current['start'], $current['end']->addDay());
        $limit = (int) $invoice->included_orders + $packs;

        return ['included' => (int) $invoice->included_orders, 'packs' => $packs, 'used' => $used, 'left' => max(0, $limit - $used)];
    }

    /**
     * Courses de la formule gratuite dans le mois civil (ou la semaine) : courses créées (ni supprimées, ni annulées, ni
     * refusées). Null : formule sans limite de courses.
     *
     * @return array{included: int, packs: int, used: int, left: int}|null
     */
    private function freeQuota(Company $company, Plan $plan): ?array
    {
        // Mois civil (ou semaine du lundi au dimanche) : la formule gratuite n'a pas de jour de paiement
        $today = CarbonImmutable::now($company->timezone)->startOfDay();
        $weekly = self::cycleOn($company, $today) === PlatformInvoice::WEEKLY;
        $start = $weekly ? $today->startOfWeek(CarbonImmutable::MONDAY) : $today->startOfMonth();
        $current = ['start' => $start, 'end' => $weekly ? $start->addDays(6) : $today->endOfMonth()->startOfDay()];
        $included = $weekly ? $plan->weeklyIncludedOrders() : $plan->included_orders;
        if ($included === null) {
            return null;
        }
        $used = Order::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')
            ->where('created_at', '>=', $current['start']->utc())->where('created_at', '<', $current['end']->addDay()->utc())
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value])->count();

        return ['included' => (int) $included, 'packs' => 0, 'used' => $used, 'left' => max(0, (int) $included - $used)];
    }

    /**
     * Formules payantes proposées à une entreprise sur la formule gratuite, avec le prix d'une période entière
     * (30 jours, ou 7 au rythme de la semaine) à partir du paiement. Null : l'entreprise n'est pas sur une formule gratuite.
     *
     * @return list<array{plan: Plan, amount: int, from: string, to: string}>|null
     */
    public function upgradeOffers(Company $company): ?array
    {
        $current = $company->isPerDelivery() ? null : $company->loadMissing('plan')->plan;
        if ($current === null || ! $current->isFree()) {
            return null;
        }

        return Plan::query()->where('is_active', true)->whereKeyNot($current->id)->orderBy('position')->orderBy('price_monthly')->get()
            ->reject(fn (Plan $plan) => $plan->isFree() || $plan->isPercent())
            ->map(fn (Plan $plan) => ['plan' => $plan, ...$this->fullPeriod($company, $plan)])
            ->values()->all();
    }

    /**
     * L'entreprise sur la formule gratuite prend une formule payante : facture d'une période entière, à payer tout de
     * suite ; la formule s'applique au paiement validé, et sa période commence ce jour-là (jusque-là, la formule
     * gratuite continue).
     */
    public function upgrade(Company $company, Plan $plan): PlatformInvoice
    {
        $offer = collect($this->upgradeOffers($company) ?? [])->first(fn (array $o) => $o['plan']->id === $plan->id);
        if ($offer === null) {
            throw ValidationException::withMessages(['plan_id' => 'Cette formule n\'est pas proposée pour votre entreprise en ce moment.']);
        }
        $today = CarbonImmutable::now($company->timezone);

        return DB::transaction(function () use ($company, $plan, $offer, $today) {
            // Une seule formule demandée à la fois : la précédente, pas encore payée, est remplacée
            PlatformInvoice::query()->where('company_id', $company->id)->where('kind', PlatformInvoice::PLAN)->unpaid()
                ->where('amount_paid', 0)->get()->each(fn (PlatformInvoice $i) => $this->void($i, 'Remplacée par la formule '.$plan->name));

            $invoice = PlatformInvoice::create([
                'company_id' => $company->id,
                'number' => $this->nextNumber($offer['from']),
                'period' => $offer['from'],
                'cycle' => $offer['cycle'],
                'pricing' => Plan::FLAT,
                'period_start' => $offer['from'],
                'period_end' => $offer['to'],
                'plan_name' => $plan->name,
                'base_amount' => $offer['amount'],
                'included_orders' => $offer['included'],
                'orders_count' => 0, 'overage_orders' => 0, 'overage_per_order' => 0, 'overage_amount' => 0,
                'total' => $offer['amount'],
                'status' => $offer['amount'] === 0 ? PlatformInvoice::PAID : PlatformInvoice::OPEN,
                'paid_at' => $offer['amount'] === 0 ? $today : null,
                'issued_at' => $today->toDateString(),
                'due_at' => $today->toDateString(),
                'last_reminder' => 'issued',
                'kind' => PlatformInvoice::PLAN,
                'prepaid' => true,
                'purchase' => ['quantity' => 1, 'unit_price' => $offer['amount'], 'plan_id' => $plan->id, 'label' => 'Formule '.$plan->name,
                    'detail' => ($offer['cycle'] === PlatformInvoice::WEEKLY ? '7' : self::MONTH_DAYS).' jours à partir du paiement validé, puis à chaque renouvellement'],
            ]);
            if ($invoice->status === PlatformInvoice::PAID) {
                $this->applyPurchase($invoice);
            }

            return $invoice;
        });
    }

    /**
     * Prix d'une formule pour une période entière à partir d'aujourd'hui, comme la facture d'avance.
     *
     * @return array{amount: int, included: ?int, cycle: string, from: string, to: string}
     */
    private function fullPeriod(Company $company, Plan $plan): array
    {
        $today = CarbonImmutable::now($company->timezone)->startOfDay();
        $cycle = self::cycleOn($company, $today);
        $amounts = $this->prepaidAmounts($plan, $cycle === PlatformInvoice::WEEKLY ? 12 / 52 : 1.0, $cycle);

        return ['amount' => $amounts['base'], 'included' => $amounts['included'], 'cycle' => $cycle, 'from' => $today->toDateString(),
            'to' => $today->addDays(self::periodDays($cycle) - 1)->toDateString()];
    }

    /**
     * Ce que l'entreprise peut acheter maintenant, avec le prix.
     *
     * @return list<array{kind: string, label: string, quantity: int, unit_price: int, total: int, detail: string}>
     */
    public function purchaseOptions(Company $company): array
    {
        // À la course livrée : seulement les packs de courses Pro (actions Jibiat IA comprises)
        if ($company->isPerDelivery()) {
            return array_map(fn (array $p) => ['kind' => PlatformInvoice::PRO_PACK, 'label' => "Pack de {$p['deliveries']} courses Pro", 'quantity' => $p['deliveries'],
                'unit_price' => $p['per_delivery'], 'total' => $p['price'], 'detail' => "{$p['deliveries']} courses livrées et {$p['deliveries']} actions Jibiat IA, sans date limite"],
                app(DeliveryBilling::class)->packs());
        }
        $plan = $company->loadMissing('plan')->plan;
        if ($plan === null) {
            return [];
        }
        $options = [];
        $current = self::currentPeriod($company);
        $today = CarbonImmutable::now($company->timezone)->startOfDay();
        $prepaid = (bool) $this->currentInvoice($company)?->prepaid;

        if ($plan->allowsExtraCouriers()) {
            // Seul achat au prorata : les jours restants de la période en cours (aujourd'hui compris)
            $days = (int) $today->diffInDays($current['end']) + 1;
            $periodDays = $current['cycle'] === PlatformInvoice::WEEKLY ? 7 : (self::isRolling($current['period']) ? self::MONTH_DAYS : $current['start']->daysInMonth);
            $monthly = $current['cycle'] === PlatformInvoice::WEEKLY ? $plan->extra_courier_price * 12 / 52 : $plan->extra_courier_price;
            // Période facturée après coup (passage au prépayé) : le livreur y est compté à la fin
            $price = $prepaid ? (int) round($monthly * $days / $periodDays) : 0;
            $options[] = ['kind' => PlatformInvoice::COURIER, 'label' => 'Un livreur en plus', 'quantity' => 1, 'unit_price' => $price, 'total' => $price,
                'detail' => $prepaid
                    ? number_format((int) $plan->extra_courier_price, 0, ',', ' ').' F par période, au prorata des '.$days.' jour(s) restant(s) jusqu\'au '.$current['end']->format('d/m').', puis repris en entier à chaque renouvellement'
                    : 'Compté sur la facture de fin de période, puis repris à chaque renouvellement'];
        }
        if ($prepaid && ! $plan->isPercent() && $plan->included_orders !== null && $plan->overage_per_order > 0) {
            $size = BillingSettings::get('orders_pack');
            $options[] = ['kind' => PlatformInvoice::ORDERS, 'label' => "Pack de {$size} courses", 'quantity' => $size, 'unit_price' => (int) $plan->overage_per_order,
                'total' => $size * (int) $plan->overage_per_order, 'detail' => 'Pour la période en cours (jusqu\'au '.$current['end']->format('d/m').')'];
        }
        $ai = app(JibiatAi::class);
        $pack = $ai->pack();
        if ($ai->enabled() && $pack['points'] > 0 && $pack['price'] > 0 && ($plan->ai_points ?? 0) > 0) {
            $options[] = ['kind' => PlatformInvoice::AI_POINTS, 'label' => "Pack de {$pack['points']} points IA", 'quantity' => $pack['points'], 'unit_price' => 0,
                'total' => $pack['price'], 'detail' => 'Ajoutés à vos points du mois'];
        }

        return $options;
    }

    /**
     * Achat payé tout de suite : facture à payer (par Wave), prise en compte dès le paiement validé.
     */
    public function purchase(Company $company, string $kind, ?int $quantity = null): PlatformInvoice
    {
        // Plusieurs tailles pour un même achat (packs de courses Pro) : celle demandée
        $option = collect($this->purchaseOptions($company))->where('kind', $kind)
            ->first(fn (array $o) => $quantity === null || $o['quantity'] === $quantity);
        if ($option === null) {
            throw ValidationException::withMessages(['kind' => 'Cet achat n\'est pas proposé pour votre formule en ce moment.']);
        }
        $current = self::currentPeriod($company);
        $today = CarbonImmutable::now($company->timezone);

        return DB::transaction(function () use ($company, $kind, $option, $current, $today) {
            $invoice = PlatformInvoice::create([
                'company_id' => $company->id,
                'number' => $this->nextNumber($current['period']),
                'period' => $kind === PlatformInvoice::AI_POINTS ? $today->format('Y-m') : $current['period'],
                'cycle' => $current['cycle'],
                'pricing' => Plan::FLAT,
                'period_start' => $today->toDateString(),
                'period_end' => $kind === PlatformInvoice::AI_POINTS ? $today->endOfMonth()->toDateString() : $current['end']->toDateString(),
                'plan_name' => $option['label'],
                'base_amount' => $option['total'],
                'orders_count' => 0, 'overage_orders' => 0, 'overage_per_order' => 0, 'overage_amount' => 0,
                'total' => $option['total'],
                'status' => $option['total'] === 0 ? PlatformInvoice::PAID : PlatformInvoice::OPEN,
                'paid_at' => $option['total'] === 0 ? $today : null,
                'issued_at' => $today->toDateString(),
                'due_at' => $today->toDateString(),
                'last_reminder' => 'issued',
                'kind' => $kind,
                'prepaid' => true,
                'purchase' => ['quantity' => $option['quantity'], 'unit_price' => $option['unit_price'], 'label' => $option['label'], 'detail' => $option['detail']],
            ]);
            if ($invoice->status === PlatformInvoice::PAID) {
                $this->applyPurchase($invoice);
            }

            return $invoice;
        });
    }

    /** Achat pas encore payé, annulé par l'entreprise */
    public function cancelPurchase(PlatformInvoice $invoice): void
    {
        if (! $invoice->isPurchase()) {
            throw ValidationException::withMessages(['invoice' => 'Seul un achat peut être annulé ici.']);
        }
        // Paiement Wave déclaré payé, en vérification : l'argent est peut-être parti, on n'annule plus
        $pending = PlatformWavePayment::query()->where('platform_invoice_id', $invoice->id)->where('status', PlatformWavePayment::PENDING);
        if ((clone $pending)->whereNotNull('claimed_at')->exists()) {
            throw ValidationException::withMessages(['invoice' => 'Votre paiement est en vérification : cet achat ne peut plus être annulé. Contactez-nous en cas d\'erreur.']);
        }
        // Paiement annoncé puis abandonné : il n'attend plus rien
        $pending->update(['status' => PlatformWavePayment::MISSING, 'decided_at' => now()]);
        $this->void($invoice, 'Achat annulé par l\'entreprise');
    }

    /** Achat payé : livreur en plus ajouté (une fois) ; packs comptés d'après les achats payés */
    private function applyPurchase(PlatformInvoice $invoice): void
    {
        if (! in_array($invoice->kind, [PlatformInvoice::COURIER, PlatformInvoice::PRO_PACK, PlatformInvoice::PLAN], true) || ($invoice->purchase['applied'] ?? false)) {
            return;
        }
        if ($invoice->kind === PlatformInvoice::PLAN) {
            $this->applyPlan($invoice);
        } elseif ($invoice->kind === PlatformInvoice::PRO_PACK) {
            // Pack de courses Pro : ajouté au solde, même si l'entreprise est repassée à l'abonnement entre-temps
            app(DeliveryBilling::class)->credit(Company::findOrFail($invoice->company_id), (int) ($invoice->purchase['quantity'] ?? 0));
        } else {
            Company::query()->whereKey($invoice->company_id)->increment('extra_couriers', (int) ($invoice->purchase['quantity'] ?? 1));
        }
        $invoice->forceFill(['purchase' => [...$invoice->purchase, 'applied' => true]])->save();
    }

    /**
     * Formule payante payée : elle remplace la formule gratuite. Sa période commence le jour du paiement validé
     * (30 jours, ou 7) ; la suivante est facturée d'avance comme d'habitude. Les livreurs suspendus par la formule
     * gratuite sont réactivés dans la limite de la nouvelle formule.
     */
    private function applyPlan(PlatformInvoice $invoice): void
    {
        $company = Company::findOrFail($invoice->company_id);
        $plan = Plan::find($invoice->purchase['plan_id'] ?? null);
        // Formule changée entre-temps par la console : le paiement reste acquis, rien n'est remplacé
        if ($plan === null || ($company->plan_id !== null && ! $company->loadMissing('plan')->plan?->isFree())) {
            return;
        }
        $paid = CarbonImmutable::now($company->timezone)->startOfDay();
        $invoice->forceFill([
            'period' => $paid->toDateString(),
            'period_start' => $paid->toDateString(),
            'period_end' => $paid->addDays(self::periodDays($invoice->cycle ?: PlatformInvoice::MONTHLY) - 1)->toDateString(),
        ])->save();
        $company->forceFill([
            'plan_id' => $plan->id,
            'plan_started_at' => $paid->toDateString(),
            'must_choose_plan' => false,
            'trial_ends_at' => null,
            'extra_couriers' => 0,
        ])->save();
        $company->setRelation('plan', $plan);
        app(PlanCouriers::class)->restore($company);
    }

    /**
     * Formule payante impayée depuis le délai de grâce, alors qu'une formule par défaut existe : l'entreprise y
     * revient (à minuit, tâche planifiée) au lieu d'être bloquée. Factures impayées sans paiement annulées (leurs
     * lignes en attente — cartes Premium, lives, recharges IA, reportées, crédit — repartent sur la facture
     * suivante), livreurs ramenés à la limite de la formule par défaut.
     *
     * @return int entreprises repassées à la formule par défaut
     */
    public function downgradeUnpaid(): int
    {
        $fallback = Plan::fallback();
        if ($fallback === null) {
            return 0;
        }
        $count = 0;
        Company::query()->where('billing_mode', DeliveryBilling::SUBSCRIPTION)->where('status', CompanyStatus::Active->value)
            ->whereNotNull('plan_id')->where('plan_id', '!=', $fallback->id)->orderBy('id')
            ->each(function (Company $company) use ($fallback, &$count) {
                $limit = now($company->timezone)->subDays(BillingSettings::get('grace_days'))->toDateString();
                $unpaid = PlatformInvoice::query()->subscriptions()->where('company_id', $company->id)->unpaid()->orderBy('due_at')->get();
                $late = $unpaid->first(fn (PlatformInvoice $i) => $i->due_at->toDateString() <= $limit);
                if ($late === null) {
                    return;
                }
                DB::transaction(function () use ($company, $fallback, $unpaid) {
                    foreach ($unpaid->where('amount_paid', 0) as $invoice) {
                        $this->release($invoice);
                        $this->void($invoice, 'Impayée : retour à la formule '.$fallback->name);
                    }
                    $company->forceFill([
                        'plan_id' => $fallback->id,
                        'plan_started_at' => now($company->timezone)->toDateString(),
                        'must_choose_plan' => false,
                        'trial_ends_at' => null,
                        'extra_couriers' => 0,
                    ])->save();
                    $company->setRelation('plan', $fallback);
                    app(PlanCouriers::class)->reduce($company);
                });
                $this->notify($company, $late, 'downgraded');
                $count++;
            });

        return $count;
    }

    /** Lignes en attente rattachées à une facture annulée : rendues à la facture suivante */
    private function release(PlatformInvoice $invoice): void
    {
        PremiumCard::query()->withoutGlobalScopes()->where('platform_invoice_id', $invoice->id)->update(['platform_invoice_id' => null]);
        AiRecharge::query()->where('platform_invoice_id', $invoice->id)->update(['platform_invoice_id' => null]);
        LiveCharge::query()->withoutGlobalScopes()->where('platform_invoice_id', $invoice->id)->update(['platform_invoice_id' => null]);
        PlatformInvoice::query()->where('carried_into_id', $invoice->id)->update(['carried_into_id' => null]);
        PlatformCredit::query()->where('platform_invoice_id', $invoice->id)->where('reason', PlatformCredit::APPLIED)->delete();
    }

    /**
     * L'entreprise sans formule choisit la sienne (« Mon abonnement ») : sa période commence aujourd'hui, à payer
     * tout de suite (formule « À la livraison » : après coup, comme toujours).
     *
     * @return PlatformInvoice|null facture à payer, s'il y en a une
     */
    public function choosePlan(Company $company, Plan $plan): ?PlatformInvoice
    {
        if (! $company->awaitsPlan()) {
            throw ValidationException::withMessages(['plan_id' => 'Votre formule est déjà choisie. Pour en changer, contactez-nous.']);
        }
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => 'Cette formule n\'est plus proposée.']);
        }

        return DB::transaction(function () use ($company, $plan) {
            $company->update([
                'plan_id' => $plan->id,
                'must_choose_plan' => false,
                'plan_started_at' => CarbonImmutable::now($company->timezone)->toDateString(),
                // Un ancien essai ne repousse pas la formule choisie
                'trial_ends_at' => null,
            ]);
            $company->setRelation('plan', $plan);
            $invoice = $this->invoiceFor($company, self::currentPeriod($company)['period'], true);

            return $invoice?->wasRecentlyCreated ? $invoice : null;
        });
    }

    /**
     * Ce que l'entreprise aurait payé sur les 30 derniers jours avec chaque formule proposée (aide au choix).
     *
     * @return list<array{plan_id: int, name: string, pricing: string, amount: int, current: bool}>
     */
    public function comparison(Company $company): array
    {
        $to = CarbonImmutable::now($company->timezone)->startOfDay();
        $from = $to->subDays(30);

        return Plan::query()->where('is_active', true)->orderBy('position')->get()
            ->map(function (Plan $plan) use ($company, $from, $to) {
                $a = $this->amounts($plan, $company, $from, $to, 1.0);

                return ['plan_id' => $plan->id, 'name' => $plan->name, 'pricing' => $plan->pricing ?: Plan::FLAT,
                    'amount' => $a['base'] + $a['overage_amount'] + $a['deliveries_amount'], 'current' => $plan->id === $company->plan_id];
            })->values()->all();
    }

    /**
     * Courses prises en charge entre deux instants : ramassées par un livreur, ou préparées à l'entrepôt. Une course
     * annulée ou refusée avant (seul moment où c'est possible), ou jamais traitée, n'est pas comptée.
     */
    public static function takenInCharge(Company $company, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return self::takenInChargeQuery($company, $from, $to)->count();
    }

    /**
     * @return Builder<Order>
     */
    public static function takenInChargeQuery(Company $company, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Order::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereNull('deleted_at')
            ->whereRaw('COALESCE(picked_up_at, prepared_at) >= ?', [$from->utc()])
            ->whereRaw('COALESCE(picked_up_at, prepared_at) < ?', [$to->utc()])
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value]);
    }

    /**
     * Rythme et bornes (premier et dernier jour) d'une période : mois AAAA-MM ou semaine ISO AAAA-Wss.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    public static function bounds(string $period, string $tz): array
    {
        if (preg_match('/^(\d{4})-W(\d{2})$/', $period, $m)) {
            $start = CarbonImmutable::now($tz)->setISODate((int) $m[1], (int) $m[2], 1)->startOfDay();

            return [PlatformInvoice::WEEKLY, $start, $start->addDays(6)];
        }
        $start = CarbonImmutable::createFromFormat('Y-m-d', "{$period}-01", $tz)->startOfDay();

        return [PlatformInvoice::MONTHLY, $start, $start->endOfMonth()->startOfDay()];
    }

    /**
     * Période d'une entreprise un jour donné (aujourd'hui par défaut), et son identifiant :
     * - celle de la facture d'abonnement (ou de la formule payée) qui couvre ce jour ;
     * - sinon une période glissante de 30 jours (7 à la semaine) comptée depuis le dernier point de départ : début de
     *   la formule (choisie, payée, retour à la formule par défaut), fin de l'essai, création, changement de mode ou
     *   de rythme, lendemain de la dernière facture. Elle s'arrête la veille du point de départ suivant.
     * Identifiant : la date du premier jour (AAAA-MM-JJ).
     *
     * @return array{period: string, cycle: string, start: CarbonImmutable, end: CarbonImmutable}
     */
    public static function currentPeriod(Company $company, ?CarbonImmutable $day = null): array
    {
        $tz = $company->timezone;
        $day = ($day ?? CarbonImmutable::now($tz))->startOfDay();
        $date = $day->toDateString();
        $covering = self::periodInvoices($company)->where('period_start', '<=', $date)->where('period_end', '>=', $date)
            ->orderByDesc('period_start')->orderByDesc('id')->first();
        if ($covering !== null) {
            return ['period' => $covering->period, 'cycle' => $covering->cycle ?: PlatformInvoice::MONTHLY,
                'start' => CarbonImmutable::parse($covering->period_start->toDateString(), $tz), 'end' => CarbonImmutable::parse($covering->period_end->toDateString(), $tz)];
        }

        // Formule « À la livraison » : toujours facturée après coup, au mois (ou à la semaine) civil
        if ($company->plan_id !== null && $company->loadMissing('plan')->plan?->isPercent()) {
            if (self::cycleOn($company, $day) === PlatformInvoice::WEEKLY) {
                $start = $day->startOfWeek(CarbonImmutable::MONDAY);

                return ['period' => $start->isoFormat('GGGG-[W]WW'), 'cycle' => PlatformInvoice::WEEKLY, 'start' => $start, 'end' => $start->addDays(6)];
            }

            return ['period' => $day->format('Y-m'), 'cycle' => PlatformInvoice::MONTHLY, 'start' => $day->startOfMonth(), 'end' => $day->endOfMonth()->startOfDay()];
        }
        $marks = collect([
            CarbonImmutable::parse($company->created_at ?? $day)->setTimezone($tz)->toDateString(),
            $company->trial_ends_at?->copy()->addDay()->toDateString(),
            $company->billing_mode_since?->toDateString(),
            $company->plan_started_at?->toDateString(),
            $company->billing_cycle_from?->toDateString(),
        ]);
        $lastEnd = self::periodInvoices($company)->where('period_end', '<', $date)->max('period_end');
        if ($lastEnd !== null) {
            $marks->push(CarbonImmutable::parse($lastEnd)->addDay()->toDateString());
        }
        $marks = $marks->filter()->map(fn (string $d) => substr($d, 0, 10));
        $anchor = CarbonImmutable::parse($marks->filter(fn (string $d) => $d <= $date)->max() ?? $date, $tz)->startOfDay();
        $cycle = self::cycleOn($company, $day);
        $length = self::periodDays($cycle);
        $start = $anchor->addDays(intdiv((int) $anchor->diffInDays($day), $length) * $length);
        $end = $start->addDays($length - 1);
        // Point de départ suivant (fin d'essai, facture déjà émise, changement de rythme) : la période s'arrête la veille
        $nextInvoice = self::periodInvoices($company)->where('period_start', '>', $date)->min('period_start');
        $next = $marks->push($nextInvoice ? substr((string) $nextInvoice, 0, 10) : null)->filter(fn (?string $d) => $d !== null && $d > $date)->min();
        if ($next !== null && $next <= $end->toDateString()) {
            $end = CarbonImmutable::parse($next, $tz)->startOfDay()->subDay();
        }

        return ['period' => $start->toDateString(), 'cycle' => $cycle, 'start' => $start, 'end' => $end];
    }

    /** Identifiant d'une période glissante (AAAA-MM-JJ), pas d'un mois ni d'une semaine civils */
    public static function isRolling(string $period): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $period);
    }

    /** Jours d'une période glissante selon le rythme */
    public static function periodDays(string $cycle): int
    {
        return $cycle === PlatformInvoice::WEEKLY ? self::WEEK_DAYS : self::MONTH_DAYS;
    }

    /**
     * Factures qui fixent les périodes d'une entreprise : abonnement non annulé (même impayé : payée en retard, la
     * période ne bouge pas), formule payée.
     *
     * @return Builder<PlatformInvoice>
     */
    public static function periodInvoices(Company $company): Builder
    {
        return PlatformInvoice::query()->where('company_id', $company->id)->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where('kind', PlatformInvoice::SUBSCRIPTION)->where('status', '!=', PlatformInvoice::VOID))
            ->orWhere(fn (Builder $q) => $q->where('kind', PlatformInvoice::PLAN)->where('status', PlatformInvoice::PAID)));
    }

    /**
     * Rythme de facturation d'un jour : le rythme actuel depuis sa date de début, l'autre avant.
     */
    public static function cycleOn(Company $company, CarbonImmutable $day): string
    {
        $cycle = $company->billing_cycle ?: PlatformInvoice::MONTHLY;
        $from = $company->billing_cycle_from;
        if ($from === null || $day->toDateString() >= $from->toDateString()) {
            return $cycle;
        }

        return $cycle === PlatformInvoice::WEEKLY ? PlatformInvoice::MONTHLY : PlatformInvoice::WEEKLY;
    }

    /**
     * Changement de rythme au prochain renouvellement : la période en cours (et la suivante si sa facture est déjà
     * émise) finit sur l'ancien rythme, la suivante commence sur le nouveau, sans jour facturé deux fois. Un changement pas encore commencé peut être annulé.
     */
    public function setCycle(Company $company, string $cycle): Company
    {
        $today = CarbonImmutable::now($company->timezone)->startOfDay();
        $from = $company->billing_cycle_from;
        $pending = $from !== null && $from->toDateString() > $today->toDateString();

        if ($cycle === ($company->billing_cycle ?: PlatformInvoice::MONTHLY)) {
            return $company;
        }
        if ($pending) {
            // Retour au rythme d'avant, avant que le changement commence
            $company->forceFill(['billing_cycle' => $cycle, 'billing_cycle_from' => null])->save();

            return $company;
        }
        // Un seul changement à la fois : les jours avant le précédent doivent avoir été facturés
        if ($from !== null && $from->toDateString() > $today->subDays(35)->toDateString()) {
            throw ValidationException::withMessages(['billing_cycle' => 'Le rythme a changé il y a moins de cinq semaines. Réessayez à partir du '.$from->addDays(36)->format('d/m/Y').'.']);
        }

        $next = self::currentPeriod($company)['end']->addDay();
        $issued = self::periodInvoices($company)->where('period_start', $next->toDateString())->max('period_end');
        if ($issued !== null) {
            $next = CarbonImmutable::parse($issued, $company->timezone)->addDay();
        }
        $company->forceFill(['billing_cycle' => $cycle, 'billing_cycle_from' => $next->toDateString()])->save();

        return $company;
    }

    /**
     * Jours d'une période facturés sur ce rythme : après la création, après l'essai, après la dernière facture,
     * et du bon côté d'un changement de rythme.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function billedDays(Company $company, string $cycle, CarbonImmutable $start, CarbonImmutable $end): ?array
    {
        $tz = $company->timezone;
        $created = CarbonImmutable::parse($company->created_at)->setTimezone($tz)->startOfDay();
        if ($created->gt($start)) {
            $start = $created;
        }
        if ($company->trial_ends_at) {
            $afterTrial = CarbonImmutable::parse($company->trial_ends_at->toDateString(), $tz)->addDay()->startOfDay();
            if ($afterTrial->gt($start)) {
                $start = $afterTrial;
            }
        }
        // Retour à l'abonnement après la course livrée : jamais les jours passés dans l'autre mode
        if ($company->billing_mode_since) {
            $since = CarbonImmutable::parse($company->billing_mode_since->toDateString(), $tz)->startOfDay();
            if ($since->gt($start)) {
                $start = $since;
            }
        }
        // Formule choisie par l'entreprise ou attribuée par la console : facturée à partir de ce jour
        if ($company->plan_started_at) {
            $chosen = CarbonImmutable::parse($company->plan_started_at->toDateString(), $tz)->startOfDay();
            if ($chosen->gt($start)) {
                $start = $chosen;
            }
        }
        // Changement de rythme dans la période : seulement les jours de ce rythme
        if ($company->billing_cycle_from !== null) {
            $switch = CarbonImmutable::parse($company->billing_cycle_from->toDateString(), $tz)->startOfDay();
            if ($cycle === ($company->billing_cycle ?: PlatformInvoice::MONTHLY)) {
                $start = $switch->gt($start) ? $switch : $start;
            } elseif ($switch->lte($end)) {
                $end = $switch->subDay();
            }
        } elseif ($cycle !== ($company->billing_cycle ?: PlatformInvoice::MONTHLY)) {
            return null;
        }
        // Jamais deux fois le même jour : factures de ce rythme (les deux rythmes se partagent les jours ci-dessus) et
        // périodes glissantes, quel que soit leur rythme
        $overlapping = self::periodInvoices($company)->where('period_start', '<=', $end->toDateString())->where('period_end', '>=', $start->toDateString())
            ->where(fn (Builder $q) => $q->where('cycle', $cycle)->orWhere('period', 'like', '____-__-__'));
        $firstStart = (clone $overlapping)->min('period_start');
        if ($firstStart !== null && CarbonImmutable::parse($firstStart, $tz)->startOfDay()->gt($start)) {
            // Jours avant une période déjà facturée : seulement eux
            $end = CarbonImmutable::parse($firstStart, $tz)->startOfDay()->subDay();
        } elseif (($last = $overlapping->max('period_end')) !== null) {
            $start = CarbonImmutable::parse($last, $tz)->addDay()->startOfDay();
        }

        return $start->gt($end) ? null : [$start, $end];
    }

    /**
     * Paiement (total ou partiel) enregistré par le super administrateur.
     *
     * @param  array{amount: int, method: string, reference?: ?string, paid_on: string, notes?: ?string}  $data
     */
    public function recordPayment(PlatformInvoice $invoice, array $data, ?User $actor): PlatformPayment
    {
        if ($invoice->status !== PlatformInvoice::OPEN) {
            throw ValidationException::withMessages(['amount' => 'Cette facture n\'est plus à payer.']);
        }
        if ($data['amount'] > $invoice->balance()) {
            throw ValidationException::withMessages(['amount' => 'Le montant dépasse le reste à payer ('.number_format($invoice->balance(), 0, ',', ' ').' F).']);
        }

        return DB::transaction(function () use ($invoice, $data, $actor) {
            $payment = PlatformPayment::create([
                'platform_invoice_id' => $invoice->id,
                'company_id' => $invoice->company_id,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'paid_on' => $data['paid_on'],
                'recorded_by' => $actor?->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->amount_paid += $data['amount'];
            if ($invoice->amount_paid >= $invoice->total) {
                $invoice->status = PlatformInvoice::PAID;
                $invoice->paid_at = now();
            }
            $invoice->save();
            if ($invoice->status === PlatformInvoice::PAID) {
                $this->applyPurchase($invoice);
            }

            return $payment;
        });
    }

    public function void(PlatformInvoice $invoice, ?string $reason): void
    {
        if ($invoice->status !== PlatformInvoice::OPEN || $invoice->amount_paid > 0) {
            throw ValidationException::withMessages(['invoice' => 'Seule une facture à payer, sans paiement, peut être annulée.']);
        }

        $invoice->update(['status' => PlatformInvoice::VOID, 'notes' => $reason]);
    }

    /**
     * Situation de paiement de l'entreprise : à jour, échéance passée, alerte, restreinte.
     *
     * @return array{state: string, amount_due: int, overdue_amount: int, days_late: int, oldest_due_at: ?string}
     */
    public function state(Company $company): array
    {
        $today = now($company->timezone)->toDateString();
        $open = PlatformInvoice::query()->subscriptions()->where('company_id', $company->id)->unpaid()->orderBy('due_at')->get();
        $overdue = $open->filter(fn (PlatformInvoice $i) => $i->due_at->toDateString() < $today);
        $daysLate = $overdue->isEmpty() ? 0 : (int) $overdue->first()->due_at->diffInDays($today);

        return [
            'state' => match (true) {
                $company->awaitsPlan() => self::CHOOSE,
                // À la course livrée : une ancienne facture d'abonnement reste due, sans jamais suspendre les courses
                $company->isPerDelivery() && $overdue->isNotEmpty() => self::DUE,
                // Formule par défaut : jamais de blocage, l'entreprise y revient au lieu d'être restreinte
                Plan::fallback() !== null && $daysLate >= BillingSettings::get('grace_days') => self::WARNING,
                default => $this->stateFor($daysLate, $overdue->isNotEmpty()),
            },
            'amount_due' => (int) $open->sum(fn (PlatformInvoice $i) => $i->balance()),
            'overdue_amount' => (int) $overdue->sum(fn (PlatformInvoice $i) => $i->balance()),
            'days_late' => $daysLate,
            'oldest_due_at' => $overdue->first()?->due_at->toDateString(),
        ];
    }

    /**
     * Plus de nouvelles courses : une facture d'abonnement impayée depuis le délai de restriction (3 jours), ou une
     * formule à choisir.
     */
    public function isRestricted(Company $company): bool
    {
        // À la course livrée : jamais de blocage des courses
        if ($company->isPerDelivery()) {
            return false;
        }
        if ($company->awaitsPlan()) {
            return true;
        }
        // Formule par défaut : une facture impayée ramène à cette formule (downgradeUnpaid) au lieu de bloquer
        if (Plan::fallback() !== null) {
            return false;
        }
        $limit = now($company->timezone)->subDays(BillingSettings::get('grace_days'))->toDateString();

        return PlatformInvoice::query()->subscriptions()->where('company_id', $company->id)->unpaid()->where('due_at', '<=', $limit)->exists();
    }

    /**
     * Rappels du jour (échéance, alerte, restriction), une seule fois par étape et par facture.
     *
     * @return int rappels envoyés
     */
    public function remind(): int
    {
        $sent = 0;

        PlatformInvoice::query()->subscriptions()->unpaid()->with('company')->orderBy('id')->each(function (PlatformInvoice $invoice) use (&$sent) {
            $today = now($invoice->company->timezone)->toDateString();
            if ($invoice->due_at->toDateString() > $today) {
                return;
            }

            $late = (int) $invoice->due_at->diffInDays($today);
            $stage = match (true) {
                $late >= BillingSettings::get('grace_days') => self::RESTRICTED,
                $late >= BillingSettings::get('warning_days') => self::WARNING,
                default => self::DUE,
            };
            // Formule par défaut : le retour à cette formule a son propre message (downgradeUnpaid)
            if ($stage === self::RESTRICTED && Plan::fallback() !== null) {
                return;
            }
            $order = ['issued' => 0, self::DUE => 1, self::WARNING => 2, self::RESTRICTED => 3];

            if (($order[$invoice->last_reminder] ?? 0) < $order[$stage]) {
                $invoice->update(['last_reminder' => $stage]);
                $this->notify($invoice->company, $invoice, $stage);
                $sent++;
            }
        });

        return $sent;
    }

    /**
     * Chiffres de la console : revenu mensuel récurrent, facturé, encaissé, reste dû.
     *
     * @return array<string, int>
     */
    public function totals(string $period): array
    {
        $companies = Company::query()->whereNotNull('plan_id')->where('billing_mode', DeliveryBilling::SUBSCRIPTION)->where('status', CompanyStatus::Active->value)->with('plan')->get();
        // Les petites factures reportées sont comptées dans la facture qui les reprend
        $invoices = PlatformInvoice::query()->whereNotIn('status', [PlatformInvoice::VOID, PlatformInvoice::CARRIED]);
        [$y, $m] = explode('-', $period);

        return [
            // Abonnements en cours hors essai
            'mrr' => (int) $companies->reject(fn (Company $c) => $c->onTrial())->sum(fn (Company $c) => $c->plan->price_monthly),
            'subscribed' => $companies->count(),
            'on_trial' => $companies->filter(fn (Company $c) => $c->onTrial())->count(),
            // Factures du mois et des semaines qui y commencent
            'invoiced' => (int) (clone $invoices)->whereYear('period_start', $y)->whereMonth('period_start', $m)->sum('total'),
            'collected' => (int) PlatformPayment::query()->whereYear('paid_on', $y)->whereMonth('paid_on', $m)->sum('amount'),
            'outstanding' => (int) PlatformInvoice::query()->unpaid()->sum(DB::raw('total - amount_paid')),
            'overdue_invoices' => PlatformInvoice::query()->unpaid()->where('due_at', '<', now()->toDateString())->count(),
        ];
    }

    private function stateFor(int $daysLate, bool $overdue): string
    {
        return match (true) {
            ! $overdue => self::OK,
            $daysLate >= BillingSettings::get('grace_days') => self::RESTRICTED,
            $daysLate >= BillingSettings::get('warning_days') => self::WARNING,
            default => self::DUE,
        };
    }

    // Numéro lisible et unique : FAC-202611-0001
    private function nextNumber(string $period): string
    {
        $prefix = config('platform.billing.invoice_prefix').'-'.str_replace('-', '', $period).'-';
        $last = PlatformInvoice::query()->where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function notify(Company $company, PlatformInvoice $invoice, string $stage): void
    {
        $admins = User::query()->where('company_id', $company->id)->where('status', UserStatus::Active->value)
            ->role(Role::Admin->value)->get();

        Notification::send($admins, new PlatformBillingNotice($invoice, $stage));
    }
}

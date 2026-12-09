<?php

namespace App\Services\Assignment;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\User;
use App\Models\Zone;
use App\Services\Finance\CourierCash;
use App\Services\Orders\OrderDispatcher;
use App\Services\Orders\OrderJournal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Chemin retour : en fin de tournée, le livreur récupère près de là où il termine les colis qu'il peut livrer le
 * jour même en rentrant, puis les livre sur son trajet.
 *
 * Phase retour d'un livreur : en service, avec des communes retour, il a déjà fait au moins une livraison de départ
 * aujourd'hui et il lui en reste au plus le nombre réglé par l'entreprise. Il termine dans les communes de ses
 * livraisons restantes (ou de sa dernière livraison). La phase s'arrête à sa première livraison retour faite :
 * il est sur le trajet.
 *
 * Tri des colis : un ramassage chez un e-commerçant de la commune où il termine lui revient seulement si la
 * livraison va vers une de ses communes retour et reste possible aujourd'hui (jour, heure limite, téléphone,
 * plafond du montant, véhicule, capacité, argent en main). Les autres colis ne lui sont pas confiés : ils suivent
 * le ramassage habituel. Sont pris les ramassages sans livreur et ceux du planning pas encore commencés ; ceux
 * confiés à la main par l'équipe ne bougent pas. Sous le nombre minimum de colis, il ne se déplace pas.
 *
 * Une fois le colis récupéré, la livraison lui est confiée dans la foulée (source « retour »).
 */
class ReturnTrips
{
    public const SOURCE = 'return';

    public function __construct(
        private readonly CourierPlanning $planning,
        private readonly DeliveryChooser $chooser,
        private readonly CourierCash $cash,
        private readonly OrderDispatcher $dispatcher,
        private readonly OrderJournal $journal,
    ) {}

    /** off, trial ou on ; off aussi quand l'automatisation est suspendue ou hors formule */
    public function mode(?Company $company): string
    {
        $mode = $company?->return_trips ?? Company::AUTO_OFF;
        if ($company === null || $mode === Company::AUTO_OFF || $company->automationPaused() || ! $company->hasFeature(PlatformFeature::ReturnTrips)) {
            return Company::AUTO_OFF;
        }

        return $mode;
    }

    /**
     * Confie aux livreurs en phase retour les ramassages qu'ils peuvent livrer en rentrant (ou le note, à l'essai).
     *
     * @return list<OrderAssignment> ramassages confiés
     */
    public function run(Company $company, ?CarbonImmutable $now = null): array
    {
        $mode = $this->mode($company);
        if ($mode === Company::AUTO_OFF) {
            return [];
        }
        $now ??= CarbonImmutable::now($company->timezone ?: config('app.timezone'));
        $couriers = $this->inReturnPhase($company, $now);
        if ($couriers === []) {
            return [];
        }

        $parents = Zone::withoutGlobalScopes()->where('company_id', $company->id)->pluck('parent_id', 'id');
        $names = Zone::withoutGlobalScopes()->where('company_id', $company->id)->pluck('name', 'id');
        $pool = $this->pool($company, $now);
        $actor = User::forCompany($company->id)->where('status', 'active')->role(Role::Admin->value)->first();
        $assigned = [];

        foreach ($couriers as $state) {
            /** @var Courier $courier */
            $courier = $state['courier'];
            $returnIds = array_values(array_map('intval', $courier->return_zone_ids ?? []));

            $mine = $pool
                ->map(function (Order $order) use ($courier, $state, $returnIds, $parents) {
                    $step = $this->step($order->delivery_zone_id, $returnIds, $parents);
                    $current = $order->getRelation('assignments')->first();
                    $ok = $step !== null
                        && in_array($this->top($order->pickup_zone_id, $parents), $state['area'], true)
                        && $current?->courier_id !== $courier->id
                        && ! in_array($courier->id, AutoAssigner::excluded($order, AssignmentType::Pickup), true)
                        && $this->chooser->fits($courier, $order);

                    return $ok ? ['order' => $order, 'step' => $step] : null;
                })
                ->filter()
                ->sortBy([['step', 'asc'], [fn ($m) => $m['order']->id, 'asc']])
                ->values();

            // Place restante : colis en cours du livreur, colis retour du jour, argent en main
            $room = min(
                $courier->max_parcels === null ? PHP_INT_MAX : $courier->max_parcels - $state['active'],
                $company->return_trips_max_parcels === null ? PHP_INT_MAX : $company->return_trips_max_parcels - $state['return_today'],
            );
            $cash = $courier->max_cash === null ? null : $courier->max_cash - $this->cash->balance($courier)['due'] - $state['cod'];
            $taken = collect();
            foreach ($mine as $m) {
                if ($taken->count() >= $room) {
                    break;
                }
                $cod = (int) $m['order']->cod_amount;
                if ($cash !== null && $cod > $cash) {
                    continue;
                }
                $cash = $cash === null ? null : $cash - $cod;
                $taken->push($m);
            }

            // Pas de déplacement pour presque rien
            if ($taken->isEmpty() || $taken->count() + $state['return_today'] < max(1, (int) $company->return_trips_min_parcels)) {
                continue;
            }

            foreach ($taken as $m) {
                /** @var Order $order */
                $order = $m['order'];
                $who = $courier->user->name;
                $why = 'sur son chemin retour (il termine à '.collect($state['area'])->map(fn ($id) => $names[$id] ?? null)->filter()->join(', ', ' et ')
                    .', il livre à '.($names[$returnIds[$m['step']]] ?? 'sa commune retour').' en rentrant)';

                if ($mode === Company::AUTO_TRIAL) {
                    if (Cache::add("return-trip-trial:{$order->id}:{$now->toDateString()}", 1, now()->addDay())) {
                        $this->journal->record($order, null, OrderEventType::Note, [
                            'note' => "Essai du chemin retour : le ramassage et la livraison auraient été confiés à {$who}, {$why}.",
                            'visible_to_merchant' => false,
                            'meta' => ['auto_trial' => 'return', 'courier_id' => $courier->id],
                        ]);
                    }

                    continue;
                }
                if ($actor === null) {
                    continue;
                }

                try {
                    $assignment = $this->dispatcher->assign($actor, $order, AssignmentType::Pickup, $courier, self::SOURCE);
                } catch (BusinessRuleException) {
                    continue;
                }
                $this->journal->record($order->fresh(), null, OrderEventType::Note, [
                    'note' => "Ramassage confié automatiquement à {$who}, {$why}.",
                    'visible_to_merchant' => false,
                    'meta' => ['auto' => 'return_pickup', 'courier_id' => $courier->id],
                ]);
                $assigned[] = $assignment;
                $pool = $pool->reject(fn (Order $o) => $o->id === $order->id)->values();
            }
        }

        return $assigned;
    }

    /**
     * Colis récupéré sur le chemin retour : la livraison va dans la foulée au livreur qui l'a en main.
     * Null si la course n'est pas concernée ou n'est plus livrable aujourd'hui (elle suit alors la règle habituelle).
     */
    public function delivery(Order $order, Company $company, CarbonImmutable $now): ?OrderAssignment
    {
        if ($this->mode($company) !== Company::AUTO_ON || $this->chooser->blocker($order, $company, $now) !== null) {
            return null;
        }
        $pickup = $order->assignments()->where('type', AssignmentType::Pickup->value)->where('status', AssignmentStatus::Completed->value)->latest('id')->first();
        if ($pickup === null || $pickup->source !== self::SOURCE || ($order->held_by_courier_id !== null && $order->held_by_courier_id !== $pickup->courier_id)) {
            return null;
        }

        $courier = Courier::forCompany($company->id)->with('user')->find($pickup->courier_id);
        $absent = $this->planning->absentOn($company->id, $now->toDateString());
        if (! $this->planning->available($courier, $absent) || ($courier->shift_ends_at !== null && $now->format('H:i') >= $courier->shift_ends_at)
            || in_array($courier->id, AutoAssigner::excluded($order, AssignmentType::Delivery), true)) {
            return null;
        }
        $parents = Zone::withoutGlobalScopes()->where('company_id', $company->id)->pluck('parent_id', 'id');
        if ($this->step($order->delivery_zone_id, array_map('intval', $courier->return_zone_ids ?? []), $parents) === null) {
            return null;
        }
        $actor = User::forCompany($company->id)->where('status', 'active')->role(Role::Admin->value)->first();
        if ($actor === null) {
            return null;
        }

        try {
            $assignment = $this->dispatcher->assign($actor, $order, AssignmentType::Delivery, $courier, self::SOURCE);
        } catch (BusinessRuleException) {
            return null;
        }
        $this->journal->record($order->fresh(), null, OrderEventType::Note, [
            'note' => "Livraison confiée automatiquement à {$courier->user->name} : sur son chemin retour, il a déjà le colis.",
            'visible_to_merchant' => false,
            'meta' => ['auto' => 'return_delivery', 'courier_id' => $courier->id],
        ]);

        return $assignment;
    }

    /**
     * La zone est-elle sur le chemin retour du livreur (une de ses communes retour, ou un de leurs quartiers) ?
     *
     * @param  Collection<int, int|null>  $parents  zone parente de chaque zone de l'entreprise
     */
    public function onPath(Courier $courier, ?int $zoneId, Collection $parents): bool
    {
        return $this->step($zoneId, array_map('intval', $courier->return_zone_ids ?? []), $parents) !== null;
    }

    /**
     * Livreurs en phase retour, avec la commune où ils terminent.
     *
     * @return list<array{courier: Courier, area: list<int>, active: int, return_today: int, cod: int}>
     */
    public function inReturnPhase(Company $company, CarbonImmutable $now): array
    {
        $absent = $this->planning->absentOn($company->id, $now->toDateString());
        $dayStart = $now->startOfDay()->utc();
        $parents = Zone::withoutGlobalScopes()->where('company_id', $company->id)->pluck('parent_id', 'id');
        $threshold = (int) ($company->return_trips_remaining ?? 2);

        $couriers = Courier::forCompany($company->id)->where('is_available', true)->whereNotNull('return_zone_ids')
            ->with(['user.company', 'assignments' => fn ($q) => $q
                ->where(fn ($w) => $w->whereIn('status', AssignmentStatus::activeValues())->orWhere('completed_at', '>=', $dayStart))
                ->with(['order' => fn ($o) => $o->withoutGlobalScopes()->select('id', 'delivery_zone_id', 'cod_amount')])
                ->orderBy('completed_at')])
            ->orderBy('id')
            ->get();

        $states = [];
        foreach ($couriers as $courier) {
            if (($courier->return_zone_ids ?? []) === [] || ! $this->planning->available($courier, $absent)
                || ($courier->shift_ends_at !== null && $now->format('H:i') >= $courier->shift_ends_at)) {
                continue;
            }
            $all = $courier->getRelation('assignments');
            $active = $all->filter(fn (OrderAssignment $a) => in_array($a->status, AssignmentStatus::active(), true));
            $deliveries = $all->filter(fn (OrderAssignment $a) => $a->type === AssignmentType::Delivery);
            $departures = $deliveries->filter(fn (OrderAssignment $a) => $a->source !== self::SOURCE);
            $remaining = $departures->filter(fn (OrderAssignment $a) => in_array($a->status, AssignmentStatus::active(), true));
            $done = $departures->filter(fn (OrderAssignment $a) => in_array($a->status, [AssignmentStatus::Completed, AssignmentStatus::Failed], true));
            $returnDone = $deliveries->contains(fn (OrderAssignment $a) => $a->source === self::SOURCE && $a->status === AssignmentStatus::Completed);

            if ($done->isEmpty() || $remaining->count() > $threshold || $returnDone) {
                continue;
            }

            // Où il termine : les communes de ses livraisons restantes, sinon celle de la dernière faite
            $ends = $remaining->isNotEmpty() ? $remaining : collect([$done->last()]);
            $area = $ends->map(fn (OrderAssignment $a) => $this->top($a->order?->delivery_zone_id, $parents))->filter()->unique()->values()->all();
            if ($area === []) {
                continue;
            }

            $states[] = [
                'courier' => $courier,
                'area' => $area,
                'active' => $active->count(),
                // Colis retour du jour : un colis compte une fois, du ramassage à la livraison
                'return_today' => $all->filter(fn (OrderAssignment $a) => $a->source === self::SOURCE && $a->status !== AssignmentStatus::Cancelled
                    && $a->status !== AssignmentStatus::Refused)->pluck('order_id')->unique()->count(),
                'cod' => (int) $active->sum(fn (OrderAssignment $a) => (int) $a->order?->cod_amount),
            ];
        }

        return $states;
    }

    /**
     * Ramassages qu'un livreur en phase retour peut reprendre : sans livreur, ou confiés par le planning et pas
     * encore commencés ; course livrable aujourd'hui.
     *
     * @return Collection<int, Order>
     */
    private function pool(Company $company, CarbonImmutable $now): Collection
    {
        $today = $now->toDateString();

        return Order::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::PickupAssigned->value])
            ->whereNull('pickup_hub_id')
            ->whereNotNull('merchant_id')
            ->whereNotNull('pickup_zone_id')
            ->whereNotNull('delivery_zone_id')
            ->where('return_requested', false)
            ->withoutToReschedule($today)
            ->dueBy($today)
            ->whereDoesntHave('assignments', fn ($q) => $q->active()->where('type', AssignmentType::Pickup->value)
                ->where(fn ($w) => $w->where('status', AssignmentStatus::InProgress->value)->orWhereNull('source')->orWhere('source', '!=', AutoAssigner::SOURCE_PLANNING)))
            ->with(['assignments' => fn ($q) => $q->active()->where('type', AssignmentType::Pickup->value)])
            ->orderBy('id')
            ->limit(300)
            ->get()
            ->filter(fn (Order $order) => ! $order->fromWarehouse() && $this->chooser->dayBlocker($order, $company, $now) === null)
            ->values();
    }

    /**
     * Rang de la commune retour qui couvre la zone (0 : la première du trajet), null si la zone n'est pas sur le trajet.
     *
     * @param  list<int>  $returnIds
     * @param  Collection<int, int|null>  $parents
     */
    private function step(?int $zoneId, array $returnIds, Collection $parents): ?int
    {
        $best = null;
        for ($id = $zoneId, $i = 0; $id !== null && $i < 6; $id = $parents[$id] ?? null, $i++) {
            $index = array_search((int) $id, $returnIds, true);
            if ($index !== false && ($best === null || $index < $best)) {
                $best = $index;
            }
        }

        return $best;
    }

    /**
     * Commune (zone de premier niveau) d'une zone.
     *
     * @param  Collection<int, int|null>  $parents
     */
    private function top(?int $id, Collection $parents): ?int
    {
        if ($id === null) {
            return null;
        }
        for ($i = 0; ($parents[$id] ?? null) !== null && $i < 6; $i++) {
            $id = (int) $parents[$id];
        }

        return (int) $id;
    }
}

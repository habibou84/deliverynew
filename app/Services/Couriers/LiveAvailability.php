<?php

namespace App\Services\Couriers;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\PlatformFeature;
use App\Enums\WebhookEvent;
use App\Models\Company;
use App\Models\Courier;
use App\Models\Merchant;
use App\Models\OrderAssignment;
use App\Models\WebhookSubscription;
use App\Models\Zone;
use App\Services\Assignment\CourierPlanning;
use App\Services\Assignment\ReturnTrips;
use App\Services\Orders\DeliveryDay;
use App\Services\Webhooks\WebhookDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Disponibilité en direct pour les e-commerçants (contrat socle 1.26, objet « availability ») : pour un point de
 * ramassage, et une destination quand elle est connue, combien de livreurs sont libres ou bientôt libres près de là,
 * et quels livreurs finissent leur tournée dans cette commune avant de rentrer par leur chemin retour.
 *
 * Compteurs et noms de zones seulement : jamais le nom, le téléphone ni la position d'un livreur. Réservé au module
 * « Disponibilité en direct » (formules Pro) ; sans lui, « live » est faux et rien d'autre n'est donné.
 *
 * « Près du point de ramassage » : à moins de NEAR_KM de sa position GPS récente quand on la connaît ; sinon son
 * dernier arrêt de la journée est dans la même commune ; sinon la commune fait partie de ses zones habituelles.
 */
class LiveAvailability
{
    public const NEAR_KM = 4.0;

    /** Calcul gardé ce temps-là (le contrat en permet 60) */
    public const CACHE_SECONDS = 30;

    private const FRESH_POSITION_MINUTES = 30;

    /** Chemins retour donnés au plus (ceux qui passent par la destination d'abord) */
    private const MAX_RETURN_TRIPS = 5;

    public function __construct(
        private readonly ReturnTrips $returns,
        private readonly CourierPlanning $planning,
        private readonly DeliveryDay $days,
    ) {}

    /** L'entreprise partage-t-elle sa disponibilité ? */
    public function shares(?Company $company): bool
    {
        return $company !== null && $company->isActive() && $company->hasFeature(PlatformFeature::LiveAvailability);
    }

    /**
     * Entreprise qui ne partage pas : rien d'autre que « live » à faux (Jibiat Marchand n'affiche rien).
     *
     * @return array<string, mixed>
     */
    public static function none(): array
    {
        return ['live' => false, 'level' => null, 'message' => null, 'return_trips' => [], 'as_of' => null];
    }

    /**
     * Disponibilité pour un marchand : depuis son lieu de ramassage habituel (et sa position précise) quand aucun
     * point de départ n'est donné.
     *
     * @return array<string, mixed>
     */
    public function forMerchant(Merchant $merchant, ?Zone $pickup = null, ?Zone $delivery = null): array
    {
        $company = Company::find($merchant->company_id);
        $own = $pickup === null || $pickup->id === $merchant->pickup_zone_id;
        $pickup ??= $merchant->pickup_zone_id ? Zone::withoutGlobalScopes()->find($merchant->pickup_zone_id) : null;
        $point = $own && $merchant->pickup_lat !== null && $merchant->pickup_lng !== null
            ? ['lat' => (float) $merchant->pickup_lat, 'lng' => (float) $merchant->pickup_lng] : null;

        return $this->for($company, $pickup, $delivery, $point, $merchant);
    }

    /**
     * @param  array{lat: float, lng: float}|null  $point  adresse précise du ramassage
     * @return array<string, mixed>
     */
    public function for(?Company $company, ?Zone $pickup, ?Zone $delivery = null, ?array $point = null, ?Merchant $merchant = null): array
    {
        if (! $this->shares($company) || $pickup === null) {
            return self::none();
        }

        $key = implode(':', ['live-availability', $company->id, $pickup->id, $delivery?->id ?? '-', $merchant?->id ?? '-',
            $point ? round($point['lat'], 3).','.round($point['lng'], 3) : '-']);

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->compute($company, $pickup, $delivery, $point, $merchant));
    }

    /**
     * Webhook « availability.changed » (chaque minute) : prévient chaque marchand abonné quand le niveau de son lieu
     * de ramassage habituel change. Le premier calcul est retenu sans envoi : rien n'a encore « changé ».
     *
     * @return int webhooks envoyés
     */
    public function notifyChanges(): int
    {
        $event = WebhookEvent::AvailabilityChanged->value;
        $sent = 0;

        WebhookSubscription::withoutGlobalScopes()->where('is_active', true)->whereNotNull('merchant_id')->get()
            ->filter(fn (WebhookSubscription $s) => $s->listensTo($event))
            ->unique(fn (WebhookSubscription $s) => $s->company_id.':'.$s->merchant_id)
            ->each(function (WebhookSubscription $s) use ($event, &$sent) {
                $merchant = Merchant::withoutGlobalScopes()->find($s->merchant_id);
                $company = Company::find($s->company_id);
                if ($merchant === null || $merchant->pickup_zone_id === null || ! $this->shares($company)) {
                    return;
                }
                $availability = $this->forMerchant($merchant);
                $key = "live-availability:sent:{$merchant->id}";
                $before = Cache::get($key);
                Cache::put($key, $availability['level'], now()->addDay());
                if ($before === null || $before === $availability['level']) {
                    return;
                }

                app(WebhookDispatcher::class)->dispatch($company->id, $merchant->id, $event, [
                    'pickup_place' => Zone::withoutGlobalScopes()->find($merchant->pickup_zone_id)?->place_code,
                    'availability' => $availability,
                ]);
                $sent++;
            });

        return $sent;
    }

    /**
     * @param  array{lat: float, lng: float}|null  $point
     * @return array<string, mixed>
     */
    private function compute(Company $company, Zone $pickup, ?Zone $delivery, ?array $point, ?Merchant $merchant): array
    {
        $now = CarbonImmutable::now($company->timezone ?: config('app.timezone'));
        $zones = Zone::withoutGlobalScopes()->where('company_id', $company->id)->get(['id', 'parent_id', 'name']);
        $parents = $zones->pluck('parent_id', 'id');
        $names = $zones->pluck('name', 'id');
        $commune = $this->returns->top($pickup->id, $parents);

        $couriers = $this->onDuty($company, $now);

        // Zone du dernier arrêt de la journée de chaque livreur (ramassage : chez le marchand ; livraison : chez le client)
        $last = OrderAssignment::query()
            ->whereIn('courier_id', $couriers->pluck('id'))
            ->whereIn('status', [AssignmentStatus::Completed->value, AssignmentStatus::Failed->value])
            ->where('completed_at', '>=', $now->startOfDay()->utc())
            ->with(['order' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'pickup_zone_id', 'delivery_zone_id')])
            ->orderBy('completed_at')
            ->get(['id', 'courier_id', 'order_id', 'type', 'completed_at'])
            ->keyBy('courier_id');

        $free = 0;
        $soon = 0;
        $nearestKm = null;
        foreach ($couriers as $courier) {
            $km = $this->distance($courier, $point);
            if (! $this->near($courier, $km, $last->get($courier->id), $commune, $parents)) {
                continue;
            }
            $remaining = $courier->activeAssignments->count();
            if ($remaining === 0) {
                $free++;
                $nearestKm = $km !== null ? min($nearestKm ?? $km, $km) : $nearestKm;
            } elseif ($remaining <= CourierAvailability::SOON) {
                $soon++;
            }
        }

        $dayOpen = $this->days->closedReason($company, $merchant) === null;
        $trips = $this->returnTrips($company, $now, $couriers, $commune, $delivery, $dayOpen, $parents, $names);

        $level = match (true) {
            $couriers->isEmpty() => 'closed',
            $free > 0 => 'available',
            collect($trips)->contains(fn (array $t) => $t['in_progress'] && $t['covers_delivery'] !== false) => 'return_trip',
            $soon > 0 => 'soon',
            default => 'busy',
        };
        $eta = match ($level) {
            'available' => $nearestKm !== null ? max(15, (int) (ceil((10 + $nearestKm * 6) / 5) * 5)) : 30,
            'return_trip' => 45,
            'soon' => 60,
            'busy' => 120,
            default => null,
        };

        return [
            'live' => true,
            'level' => $level,
            'message' => $this->message($level, $free, $soon, $eta, $trips, $dayOpen),
            'pickup_zone' => $pickup->fullName(),
            'couriers_free' => $free,
            'couriers_soon' => $soon,
            'pickup_eta_minutes' => $eta,
            'cutoff_time' => $company->cutoffFor(),
            'return_trips' => $trips,
            'as_of' => now()->toIso8601String(),
        ];
    }

    /**
     * Livreurs en service : disponibles, compte actif, pas absents, journée pas finie.
     *
     * @return Collection<int, Courier>
     */
    private function onDuty(Company $company, CarbonImmutable $now): Collection
    {
        $absent = $this->planning->absentOn($company->id, $now->toDateString());

        return Courier::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('is_available', true)
            ->whereHas('user', fn ($q) => $q->where('status', 'active'))
            ->with(['user.company', 'zones:id,parent_id', 'activeAssignments' => fn ($q) => $q
                ->with(['order' => fn ($o) => $o->withoutGlobalScopes()->select('id', 'delivery_zone_id')])])
            ->get()
            ->filter(fn (Courier $c) => $this->planning->available($c, $absent)
                && ! ($c->shift_ends_at !== null && $now->format('H:i') >= $c->shift_ends_at))
            ->values();
    }

    /**
     * @param  array{lat: float, lng: float}|null  $point
     */
    private function distance(Courier $courier, ?array $point): ?float
    {
        $fresh = $courier->current_lat !== null && $courier->current_lng !== null
            && $courier->last_location_at?->gt(now()->subMinutes(self::FRESH_POSITION_MINUTES));

        return $fresh && $point !== null
            ? CourierAvailability::km((float) $courier->current_lat, (float) $courier->current_lng, $point['lat'], $point['lng'])
            : null;
    }

    /**
     * @param  Collection<int, int|null>  $parents
     */
    private function near(Courier $courier, ?float $km, ?OrderAssignment $last, ?int $commune, Collection $parents): bool
    {
        if ($km !== null) {
            return $km <= self::NEAR_KM;
        }
        if ($last !== null) {
            $stop = $last->type === AssignmentType::Delivery ? $last->order?->delivery_zone_id : $last->order?->pickup_zone_id;

            return $stop !== null && $this->returns->top($stop, $parents) === $commune;
        }

        return $courier->zones->contains(fn (Zone $z) => $this->returns->top($z->id, $parents) === $commune);
    }

    /**
     * Livreurs qui finissent leur tournée dans la commune du ramassage puis rentrent : déjà en phase retour, ou plus
     * tard dans la journée (une de leurs livraisons restantes est dans cette commune).
     *
     * @param  Collection<int, Courier>  $couriers
     * @param  Collection<int, int|null>  $parents
     * @param  Collection<int, string>  $names
     * @return list<array{ends_in: string, heads_to: list<string>, in_progress: bool, covers_delivery: bool|null}>
     */
    private function returnTrips(Company $company, CarbonImmutable $now, Collection $couriers, ?int $commune, ?Zone $delivery, bool $dayOpen, Collection $parents, Collection $names): array
    {
        if ($commune === null || $this->returns->mode($company) === Company::AUTO_OFF) {
            return [];
        }

        $trip = fn (Courier $c, bool $inProgress) => [
            'ends_in' => (string) $names->get($commune),
            'heads_to' => collect($c->return_zone_ids ?? [])->map(fn ($id) => $names->get((int) $id))->filter()->values()->all(),
            'in_progress' => $inProgress,
            // Destination sur son chemin : livraison possible aujourd'hui si la journée est ouverte
            'covers_delivery' => $delivery === null ? null : ($dayOpen && $this->returns->onPath($c, $delivery->id, $parents)),
        ];

        $trips = [];
        $inPhase = [];
        foreach ($this->returns->inReturnPhase($company, $now) as $state) {
            $inPhase[] = $state['courier']->id;
            if (in_array($commune, $state['area'], true)) {
                $trips[] = $trip($state['courier'], true);
            }
        }

        // Plus tard : il a encore des livraisons de départ, dont une dans cette commune
        foreach ($couriers as $courier) {
            if (($courier->return_zone_ids ?? []) === [] || in_array($courier->id, $inPhase, true)) {
                continue;
            }
            $passes = $courier->activeAssignments
                ->filter(fn (OrderAssignment $a) => $a->type === AssignmentType::Delivery && $a->source !== ReturnTrips::SOURCE)
                ->contains(fn (OrderAssignment $a) => $this->returns->top($a->order?->delivery_zone_id, $parents) === $commune);
            if ($passes) {
                $trips[] = $trip($courier, false);
            }
        }

        return collect($trips)
            ->filter(fn (array $t) => $t['heads_to'] !== [])
            ->sortBy(fn (array $t) => [$t['covers_delivery'] === true ? 0 : 1, $t['in_progress'] ? 0 : 1])
            ->take(self::MAX_RETURN_TRIPS)
            ->values()->all();
    }

    /**
     * @param  list<array{ends_in: string, heads_to: list<string>, in_progress: bool, covers_delivery: bool|null}>  $trips
     */
    private function message(string $level, int $free, int $soon, ?int $eta, array $trips, bool $dayOpen): string
    {
        $plural = fn (int $n, string $one, string $many) => $n.' '.($n > 1 ? $many : $one);
        $when = $eta !== null && $eta >= 60 ? 'dans '.intdiv($eta, 60).' h environ' : "dans {$eta} min environ";

        $text = match ($level) {
            'available' => $plural($free, 'livreur libre', 'livreurs libres')." près de chez vous : ramassage {$when}.",
            'return_trip' => $this->tripText(collect($trips)->first(fn (array $t) => $t['in_progress'] && $t['covers_delivery'] !== false)),
            'soon' => $plural($soon, 'livreur termine ses', 'livreurs terminent leurs')." courses près de chez vous : ramassage {$when}.",
            'busy' => "Tous les livreurs sont occupés : ramassage {$when}.",
            default => 'Aucun livreur en service en ce moment.',
        };

        return $level !== 'closed' && ! $dayOpen ? $text.' Livraison demain.' : $text;
    }

    /**
     * @param  array{ends_in: string, heads_to: list<string>, in_progress: bool, covers_delivery: bool|null}  $trip
     */
    private function tripText(array $trip): string
    {
        $to = collect($trip['heads_to']);
        $heads = $to->count() > 1 ? $to->slice(0, -1)->implode(', ').' et '.$to->last() : (string) $to->first();

        return "Un livreur finit sa tournée à {$trip['ends_in']} et rentre vers {$heads}"
            .($trip['covers_delivery'] === true ? ' : livraison possible aujourd\'hui.' : '.');
    }
}

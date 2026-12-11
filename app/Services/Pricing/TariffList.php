<?php

namespace App\Services\Pricing;

use App\Exceptions\BusinessRuleException;
use App\Models\Merchant;
use App\Models\PricingGrid;
use App\Models\PricingGroup;
use App\Models\PricingRule;
use App\Models\Zone;
use App\Services\Zones\StandardZones;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Jibiat\Socle\Places\Places;

/**
 * Tarifs d'une entreprise depuis un point de départ (contrat socle 1.24, schéma « tariffs ») : ce que Jibiat
 * Marchand montre à une boutique, avant la connexion (grille par défaut) comme après (ses propres prix).
 * Les prix sont ceux de PricingService : exactement ce qu'une course coûtera.
 */
class TariffList
{
    public function __construct(private readonly StandardZones $zones, private readonly PricingService $pricing) {}

    /**
     * @param  Merchant  $merchant  marchand connecté, ou marchand vide (company_id seul) pour la grille par défaut
     * @return array{defined: bool, pickup: array{place: string|null, zone: string|null, covered: bool, message: string|null}|null, lines: list<array{zone: string, place: string|null, price: int|null, is_shipping: bool}>}
     */
    public function for(Merchant $merchant, ?string $pickupPlace): array
    {
        $defined = $this->defined($merchant);
        $pickup = $this->pickupZone($merchant, $pickupPlace);

        if ($pickupPlace === null && $pickup === null) {
            return ['defined' => $defined, 'pickup' => null, 'lines' => []];
        }
        if ($pickup === null || ! $pickup->acceptsPickup()) {
            $label = $pickup?->fullName() ?? Places::label((string) $pickupPlace) ?? 'ce lieu';

            return [
                'defined' => $defined,
                'pickup' => ['place' => $pickupPlace, 'zone' => $pickup?->fullName(), 'covered' => false, 'message' => "Ne ramasse pas à {$label}."],
                'lines' => [],
            ];
        }

        $key = "tariffs:{$merchant->company_id}:".($merchant->id ?? 0).":{$pickup->id}";

        return [
            'defined' => $defined,
            'pickup' => ['place' => $pickupPlace ?? $pickup->place_code, 'zone' => $pickup->fullName(), 'covered' => true, 'message' => null],
            'lines' => $defined ? Cache::remember($key, now()->addMinutes(5), fn () => $this->lines($merchant, $pickup)) : [],
        ];
    }

    /** L'entreprise a-t-elle écrit au moins un prix (trajet, groupe de lieux ou prix de base) ? */
    private function defined(Merchant $merchant): bool
    {
        $grids = PricingGrid::forCompany($merchant->company_id)
            ->where(fn ($q) => $q->where('is_default', true)->when($merchant->pricing_grid_id, fn ($q, $id) => $q->orWhere('id', $id)))
            ->get(['id', 'base_price']);

        return $grids->contains(fn (PricingGrid $g) => $g->base_price !== null)
            || PricingRule::whereIn('pricing_grid_id', $grids->pluck('id'))->exists()
            || PricingGroup::whereIn('pricing_grid_id', $grids->pluck('id'))->exists();
    }

    private function pickupZone(Merchant $merchant, ?string $pickupPlace): ?Zone
    {
        if ($pickupPlace !== null) {
            return $this->zones->zoneForPlace($merchant->company_id, $pickupPlace)?->load('parent');
        }

        return $merchant->pickup_zone_id ? Zone::forCompany($merchant->company_id)->with('parent')->find($merchant->pickup_zone_id) : null;
    }

    /**
     * Une ligne par commune, plus une par quartier dont le prix diffère de celui de sa commune.
     *
     * @return list<array{zone: string, place: string|null, price: int|null, is_shipping: bool}>
     */
    private function lines(Merchant $merchant, Zone $pickup): array
    {
        $zones = Zone::forCompany($merchant->company_id)->offered()->orderBy('sort_order')->orderBy('name')->get();
        $children = $zones->whereNotNull('parent_id')->groupBy('parent_id');
        $line = fn (Zone $zone, string $name, ?int $price) => ['zone' => $name, 'place' => $zone->place_code, 'price' => $price, 'is_shipping' => (bool) $zone->is_shipping];

        $lines = [];
        foreach ($zones->whereNull('parent_id') as $top) {
            $price = $this->price($merchant, $pickup, $top);
            $lines[] = $line($top, $top->name, $price);
            /** @var Collection<int, Zone> $inside */
            $inside = $children->get($top->id, collect());
            foreach ($inside as $child) {
                $childPrice = $this->price($merchant, $pickup, $child);
                if ($childPrice !== $price) {
                    $lines[] = $line($child, $top->name.' › '.$child->name, $childPrice);
                }
            }
        }

        return $lines;
    }

    private function price(Merchant $merchant, Zone $pickup, Zone $delivery): ?int
    {
        try {
            return $this->pricing->quote($merchant, $pickup, $delivery)->total();
        } catch (BusinessRuleException) {
            return null;
        }
    }
}

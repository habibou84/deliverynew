<?php

namespace App\Services\Connect;

use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\Merchant;
use App\Services\Couriers\LiveAvailability;
use App\Services\Orders\DeliveryDay;
use App\Services\Pricing\PricingService;
use App\Services\Zones\StandardZones;
use Jibiat\Socle\Places\Places;

/**
 * Devis de l'annuaire (contrat socle 1.12) : pour chaque entreprise de l'annuaire, livre-t-elle ce lieu, à quel prix
 * et à partir de quel jour. Le prix est celui de sa grille par défaut, celle que reçoit un nouveau marchand : c'est
 * le prix appliqué après la connexion.
 */
class DirectoryQuotes
{
    public function __construct(
        private readonly StandardZones $zones,
        private readonly PricingService $pricing,
        private readonly DeliveryDay $days,
        private readonly LiveAvailability $live,
    ) {}

    /**
     * @param  array{delivery_place: string, pickup_place?: string|null, weight_kg?: float|null, fragile?: bool|null, slugs?: list<string>|null}  $data
     * @return list<array{slug: string, covered: bool, total: int|null, zone: string|null, earliest_date: string|null, message: string|null, pickup_covered: bool|null}>
     */
    public function for(array $data): array
    {
        if (Places::find($data['delivery_place']) === null) {
            return [];
        }

        return Directory::listed()
            ->when(! empty($data['slugs']), fn ($q) => $q->whereIn('slug', $data['slugs']))
            ->orderBy('name')->limit(50)->get()
            ->map(fn (Company $company) => $this->quote($company, $data))
            ->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{slug: string, covered: bool, total: int|null, zone: string|null, earliest_date: string|null, message: string|null, pickup_covered: bool|null}
     */
    private function quote(Company $company, array $data): array
    {
        $none = fn (string $message, ?bool $pickupCovered = null, ?string $zone = null) => [
            'slug' => $company->slug, 'covered' => false, 'total' => null, 'zone' => $zone, 'earliest_date' => null,
            'message' => $message, 'pickup_covered' => $pickupCovered,
        ];

        $delivery = $this->zones->zoneForPlace($company->id, $data['delivery_place']);
        if ($delivery === null) {
            return $none('Ne livre pas ce lieu.');
        }
        // Point de départ donné (contrat 1.24) : l'entreprise doit y ramasser. Sans lui, ou lieu inconnu de la liste
        // commune : prix de la zone de livraison.
        $from = $data['pickup_place'] ?? null;
        $known = $from !== null && Places::find($from) !== null;
        $pickup = $this->zones->zoneForPlace($company->id, $from)?->load('parent');
        if ($known && ($pickup === null || ! $pickup->acceptsPickup())) {
            return $none('Ne ramasse pas à '.($pickup?->fullName() ?? Places::label($from)).'.', false, $delivery->fullName());
        }
        $pickup ??= $delivery;

        // Nouveau marchand : ni grille négociée ni niveau Premium
        $merchant = new Merchant;
        $merchant->company_id = $company->id;

        try {
            $quote = $this->pricing->quote($merchant, $pickup, $delivery, [
                'is_fragile' => (bool) ($data['fragile'] ?? false),
                'weight_kg' => isset($data['weight_kg']) ? (float) $data['weight_kg'] : null,
            ]);
        } catch (BusinessRuleException) {
            return $none('Pas de tarif pour ce trajet.');
        }

        $day = $this->days->status($company);

        return [
            'slug' => $company->slug,
            'covered' => true,
            'total' => $quote->total(),
            'zone' => $delivery->fullName(),
            'earliest_date' => $day['closed'] ? $day['next_day'] : $day['today'],
            'message' => null,
            'pickup_covered' => $known ? true : null,
            // Disponibilité en direct (contrat 1.26), seulement depuis un point de départ connu
            ...($known ? ['availability' => $this->live->for($company, $pickup, $delivery)] : []),
        ];
    }
}

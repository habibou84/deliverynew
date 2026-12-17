<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Connect\Directory;
use App\Services\Couriers\LiveAvailability;
use App\Services\Zones\StandardZones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Jibiat\Socle\Places\Places;

/**
 * Entreprises de l'annuaire qui ont des livreurs disponibles en direct près d'un point de départ (contrat socle 1.26,
 * directory-availability), sans clé : Jibiat Marchand les montre sur la page des commandes, même à un marchand qui
 * n'y est pas encore connecté. Seules celles qui partagent leur disponibilité (formule Pro) et ramassent là.
 */
class DirectoryAvailabilityController extends Controller
{
    public function __invoke(Request $request, LiveAvailability $live, StandardZones $zones): JsonResponse
    {
        $data = $request->validate([
            'pickup_place' => ['required', 'string', 'max:120'],
            'delivery_place' => ['nullable', 'string', 'max:120'],
        ]);
        if (Places::find($data['pickup_place']) === null) {
            return response()->json(['data' => []]);
        }

        $rows = Directory::listed()->orderBy('name')->limit(50)->get()
            ->filter(fn (Company $company) => $live->shares($company))
            ->map(function (Company $company) use ($data, $live, $zones) {
                $pickup = $zones->zoneForPlace($company->id, $data['pickup_place'])?->load('parent');
                if ($pickup === null || ! $pickup->acceptsPickup()) {
                    return null;
                }
                $delivery = isset($data['delivery_place']) ? $zones->zoneForPlace($company->id, $data['delivery_place']) : null;

                return ['slug' => $company->slug, 'availability' => $live->for($company, $pickup, $delivery)];
            })
            ->filter()
            // Les plus disponibles d'abord
            ->sortBy(fn (array $r) => array_search($r['availability']['level'], ['available', 'return_trip', 'soon', 'busy', 'closed'], true))
            ->values();

        return response()->json(['data' => $rows]);
    }
}

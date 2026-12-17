<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Zone;
use App\Services\Couriers\LiveAvailability;
use App\Services\Orders\ZoneResolver;
use App\Services\Pricing\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
{
    /**
     * Devis instantané (affiché pendant la saisie d'une course).
     */
    public function __invoke(Request $request, PricingService $pricing): JsonResponse
    {
        $user = $request->user();

        // Zones données par leur nom (« Cocody ») : même règle que la création de course
        if ($errors = app(ZoneResolver::class)->resolveInto($request, $user->company_id)) {
            throw ValidationException::withMessages($errors);
        }

        $zone = Rule::exists('zones', 'id')->where('company_id', $user->company_id);

        $data = $request->validate([
            // Sans marchand (e-commerçant créé avec la course) : tarifs par défaut, zone de ramassage obligatoire
            'merchant_id' => ['nullable', 'integer', Rule::exists('merchants', 'id')->where('company_id', $user->company_id)],
            'pickup_zone_id' => [Rule::requiredIf($user->merchant_id === null && ! $request->filled('merchant_id')), 'nullable', 'integer', $zone],
            'delivery_zone_id' => ['required_without_all:delivery_zone,delivery_place', 'nullable', 'integer', $zone],
            // Codes de la liste commune (contrat 1.24), déjà traduits en zones ci-dessus
            'pickup_place' => ['nullable', 'string', 'max:120'],
            'delivery_place' => ['nullable', 'string', 'max:120'],
            'is_express' => ['sometimes', 'boolean'],
            'is_fragile' => ['sometimes', 'boolean'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
        ]);

        $merchantId = $user->merchant_id ?? $data['merchant_id'] ?? null;
        $merchant = $merchantId ? Merchant::findOrFail($merchantId) : (new Merchant)->forceFill(['company_id' => $user->company_id]);
        $pickupZone = Zone::findOrFail($data['pickup_zone_id'] ?? $merchant->pickup_zone_id);
        $deliveryZone = Zone::findOrFail($data['delivery_zone_id']);

        // Point de départ choisi pour ce devis : l'entreprise doit y ramasser (comme à la création de la course)
        if (isset($data['pickup_zone_id']) && ! $pickupZone->load('parent')->acceptsPickup()) {
            throw ValidationException::withMessages([
                isset($data['pickup_place']) ? 'pickup_place' : 'pickup_zone_id' => "Pas de ramassage à {$pickupZone->fullName()}.",
            ]);
        }

        return response()->json(['data' => [
            ...$pricing->quote($merchant, $pickupZone, $deliveryZone, $data)->toArray(),
            // Expédition : frais du transporteur en plus, facturés au réel
            'is_shipping' => $deliveryZone->is_shipping,
            'shipping_fee_estimate' => $deliveryZone->is_shipping ? $deliveryZone->shipping_fee_estimate : null,
            // API publique (Jibiat Marchand, contrat 1.26) : disponibilité en direct des livreurs pour ce trajet
            ...($request->routeIs('public.*') && $merchantId ? [
                'availability' => app(LiveAvailability::class)->forMerchant($merchant, isset($data['pickup_zone_id']) ? $pickupZone : null, $deliveryZone),
            ] : []),
        ]]);
    }
}

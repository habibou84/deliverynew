<?php

namespace App\Http\Controllers\Api\PublicV1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\URL;

/**
 * Étiquette d'une course à imprimer sans connexion (contrat 1.5, champ « label_url » de l'API publique) : lien signé,
 * valable 7 jours au moins, vers la page /etiquette-partagee/{id}/{expiration}/{jeton} de l'entreprise, qui lit ici les seules données
 * imprimées sur l'étiquette.
 */
class SharedLabelController extends Controller
{
    /** Plus d'étiquette à imprimer : course annulée, refusée ou dont le colis est parti avec une autre course */
    private const NO_LABEL = [OrderStatus::Cancelled, OrderStatus::Rejected, OrderStatus::Reassigned];

    /**
     * Lien de l'étiquette, ou null quand il n'y a plus rien à imprimer. L'expiration est arrondie au jour (entre 7 et
     * 8 jours) : le lien ne change qu'une fois par jour, pas à chaque lecture ou webhook.
     */
    public static function url(Order $order): ?string
    {
        if (in_array($order->status, self::NO_LABEL, true)) {
            return null;
        }

        // Signature du seul chemin de l'API (pas de l'hôte) : valable quelle que soit l'adresse de l'entreprise
        $signed = URL::temporarySignedRoute('public.labels.show', now()->startOfDay()->addDays(8), ['order' => $order->id], absolute: false);

        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        // Forme du contrat (exemples) : /etiquette-partagee/{course}/{expiration}/{jeton}, l'expiration lisible par
        // Jibiat Marchand pour redemander le lien à temps
        return $order->company->url('/etiquette-partagee/'.$order->id.'/'.$query['expires'].'/'.$query['signature']);
    }

    public function show(int $order): JsonResponse
    {
        $order = Order::query()->withoutGlobalScope(CompanyScope::class)
            ->with(['company', 'merchant', 'pickupZone', 'deliveryZone'])->findOrFail($order);
        abort_if(in_array($order->status, self::NO_LABEL, true), 404);

        return response()->json(['data' => [
            'company' => ['name' => $order->company->name],
            // Mêmes champs que l'étiquette de l'application (ShippingLabel.vue), rien de plus
            'order' => [
                'id' => $order->id,
                'tracking_code' => $order->tracking_code,
                'created_at' => $order->created_at,
                'merchant' => $order->merchant ? ['business_name' => $order->merchant->business_name] : null,
                'pickup' => ['zone_name' => $order->pickupZone?->name, 'phone' => $order->pickup_phone],
                'recipient' => ['name' => $order->recipient_name, 'phone' => $order->recipient_phone],
                'delivery' => [
                    'zone_name' => $order->deliveryZone?->name,
                    'address' => $order->delivery_address,
                    'landmark' => $order->delivery_landmark,
                    'scheduled_date' => $order->delivery_scheduled_date?->toDateString(),
                    'time_slot' => $order->delivery_time_slot,
                ],
                'is_shipping' => (bool) $order->is_shipping,
                'shipping' => $order->is_shipping ? ['city' => $order->shipping_city] : null,
                'package' => ['is_fragile' => (bool) $order->is_fragile, 'is_express' => (bool) $order->is_express],
                'amounts' => ['cod_amount' => $order->cod_amount],
            ],
        ]]);
    }
}

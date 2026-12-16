<?php
// Démo Jibiat Marchand (boutique demo) : six commandes du jour confiées au livreur de la boutique, quatre livrées et
// payées en espèces (pas encore versées), deux en route : Caisse et Livraisons montrent l'argent chez le livreur.
//   cd ecommerce && php artisan tinker --execute="require '../deliverynew/tools/motion/demo-argent-marchand.php';"
use App\Enums\ShipmentStatus;
use App\Models\Courier;
use App\Models\Place;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\Orders\OrderDesk;
use App\Services\Shipping\ShipmentDesk;

$store = Store::where('slug', 'demo')->firstOrFail();
$owner = $store->owner ?? App\Models\User::find($store->owner_id);
$desk = app(OrderDesk::class);
$ship = app(ShipmentDesk::class);
$courier = Courier::where('store_id', $store->id)->firstOrFail();
$variants = ProductVariant::whereHas('product', fn ($q) => $q->where('store_id', $store->id))->whereHas('levels', fn ($q) => $q->where('on_hand', '>', 2))->take(6)->get();
$people = [['Awa Koné', 'Yopougon'], ['Brice Yao', 'Angré'], ['Nadia Bamba', 'Riviera'], ['Ismaël Ouattara', 'Marcory'], ['Clarisse Kouadio', 'Koumassi'], ['Jean Konan', 'Treichville']];
foreach ($people as $i => [$name, $where]) {
    try {
        $order = $desk->create($store, [
            'source' => $i % 2 ? 'facebook' : 'whatsapp', 'customer_name' => $name, 'customer_phone' => '+22507'.str_pad((string) (10203040 + $i * 1111), 8, '0'),
            'delivery_method' => 'delivery', 'shipping_place_id' => Place::whereNull('store_id')->where('name', $where)->value('id'), 'confirmed' => true,
            'items' => [['variant_id' => $variants[$i % $variants->count()]->id, 'quantity' => 1]],
        ], $owner);
        $shipment = $ship->assignCourier($order->fresh(), $courier, [], $owner);
        $ship->updateManually($shipment, $i < 4 ? ShipmentStatus::Delivered : ShipmentStatus::InTransit, null, null, $owner);
        echo "✓ {$name} ".($i < 4 ? 'livrée' : 'en route').PHP_EOL;
    } catch (Throwable $e) {
        echo "✗ {$name} : ".$e->getMessage().PHP_EOL;
    }
}
echo 'Chez '.$courier->name.' : '.$courier->fresh()->cashHeld().' F'.PHP_EOL;

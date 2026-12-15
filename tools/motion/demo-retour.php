<?php
// Chemin retour pour la vidéo J7 (base locale de démonstration, après demo-jour.php) : l'entreprise active le chemin
// retour, Koffi Livreur a pour communes retour Cocody → Adjamé → Yopougon, et un colis d'Angré pour Yopougon Sideci
// lui est confié en fin de tournée (mission « Chemin retour »).
//   php tools/motion/demo-retour.php   (affiche le numéro de la course)
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Company;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderAssignment;

$company = Company::query()->firstOrFail();
$company->forceFill(['return_trips' => 'on'])->save();
$koffi = Courier::withoutGlobalScopes()->findOrFail(1);
$koffi->forceFill(['return_zone_ids' => [68, 25, 159]])->save();

$order = Order::withoutGlobalScopes()->where('status', 'confirmed')->orderBy('id')->firstOrFail();
$order->forceFill([
    'pickup_zone_id' => 69, 'pickup_address' => 'Angré 8e tranche, Boutique Chic', 'pickup_contact_name' => 'Boutique Chic',
    'delivery_zone_id' => 166, 'delivery_address' => 'Yopougon Sideci, près de la pharmacie', 'recipient_name' => 'Aminata Diallo',
    'description' => '2 robes', 'status' => 'pickup_assigned', 'pickup_courier_id' => $koffi->id,
])->save();
OrderAssignment::withoutGlobalScopes()->where('order_id', $order->id)->delete();
$now = now();
OrderAssignment::withoutGlobalScopes()->create([
    'order_id' => $order->id, 'courier_id' => $koffi->id, 'type' => 'pickup', 'status' => 'assigned', 'source' => 'return',
    'order_status_before' => 'confirmed', 'assigned_at' => $now,
]);
echo "ORDER_RETOUR={$order->id}\n";

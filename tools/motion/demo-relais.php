<?php
// Relais entre livreurs pour la vidéo J1 (base locale de démonstration) : trois colis ramassés par le livreur de la
// démo (0700000004) doivent être livrés par un autre livreur ; le relais est proposé, son écran « À remettre » montre
// le QR code et le code à 4 chiffres.
//   php tools/motion/demo-relais.php
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config(['broadcasting.default' => 'log']);

use App\Models\Company;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\User;
use App\Services\Couriers\ParcelRelays;

$giver = Courier::withoutGlobalScopes()->where('user_id', User::query()->where('phone', 'like', '%700000004')->value('id'))->firstOrFail();
$company = Company::query()->findOrFail($giver->company_id);
$company->forceFill(['relays_enabled' => true, 'relay_required' => true])->save();
$receiver = Courier::withoutGlobalScopes()->where('company_id', $company->id)->where('id', '<>', $giver->id)->orderBy('id')->firstOrFail();

$orders = Order::withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'confirmed')->orderByDesc('id')->take(3)->get();
foreach ($orders as $order) {
    $order->forceFill(['status' => 'delivery_assigned', 'held_by_courier_id' => $giver->id, 'pickup_courier_id' => $giver->id, 'delivery_courier_id' => $receiver->id])->save();
    OrderAssignment::withoutGlobalScopes()->where('order_id', $order->id)->delete();
    OrderAssignment::withoutGlobalScopes()->create([
        'order_id' => $order->id, 'courier_id' => $receiver->id, 'type' => 'delivery', 'status' => 'assigned', 'source' => 'manual',
        'order_status_before' => 'picked_up', 'assigned_at' => now(),
    ]);
}
Illuminate\Support\Facades\Auth::login(User::query()->findOrFail($giver->user_id));
$ids = ParcelRelays::awaitingQuery()->where('held_by_courier_id', $giver->id)->whereRaw('COALESCE(orders.return_courier_id, orders.delivery_courier_id) = ?', [$receiver->id])->pluck('id')->all();
$relay = app(ParcelRelays::class)->offer($giver, $receiver, $ids);
echo "Relais {$giver->id} → {$receiver->id} : ".count($ids)." colis, code {$relay->code}\n";

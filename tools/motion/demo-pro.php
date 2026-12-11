<?php

/**
 * Les fonctions Pro en marche chez « Livraison Express CI », pour filmer : paiement à la porte (Wave et Orange Money,
 * téléphone de l'agence relié), preuve d'appel et réponse du client au message du matin sur une course de Koffi.
 *
 * Base locale uniquement, après tools/motion/demo-jour.php :
 *   php tools/motion/demo-pro.php          → affiche les numéros de courses à donner à capture-pro.cjs
 */

use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\Courier;
use App\Models\DoorPayment;
use App\Models\Order;
use App\Models\OrderCall;
use App\Models\User;
use App\Services\Couriers\CallProofs;
use App\Services\Orders\PaymentChoices;
use App\Services\Payments\DoorPayments;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;

foreach (['QUEUE_CONNECTION' => 'sync', 'BROADCAST_CONNECTION' => 'null', 'WHATSAPP_DRIVER' => 'log', 'SMS_DRIVER' => 'log'] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->environment('production')) {
    exit("Fonctions Pro de démonstration : base locale uniquement.\n");
}

Model::preventLazyLoading(false);

$company = Company::where('slug', 'livraison-express-ci')->firstOrFail();
$koffi = User::where('phone', '+2250700000004')->firstOrFail();
$courier = Courier::withoutGlobalScopes()->where('user_id', $koffi->id)->firstOrFail();

// Paiement à la porte : lien marchand Wave et numéro Orange Money de l'agence (factices), téléphone relié
$company->forceFill(['wave_door_link' => 'https://pay.wave.com/m/M_ci_demoJibiat/c/ci/', 'orange_door_number' => '+2250707123456'])->save();
app(DoorPayments::class)->linkGateway($company);

// Une course de Koffi à livrer, avec de l'argent à encaisser
$order = Order::withoutGlobalScopes()->where('company_id', $company->id)->where('delivery_courier_id', $courier->id)
    ->whereIn('status', [OrderStatus::OutForDelivery->value, OrderStatus::DeliveryAssigned->value])->where('cod_amount', '>', 0)
    ->where('is_shipping', false)->orderByDesc('status')->orderBy('id')->firstOrFail();
$order->forceFill([
    'recipient_name' => 'Mariam Touré',
    // Le client a répondu au message du matin : il paiera par mobile money
    'payment_choice_asked_at' => now()->subHours(3), 'payment_choice' => PaymentChoices::MOBILE_MONEY, 'payment_choice_at' => now()->subHours(3)->addMinutes(8),
])->save();

// Rien de payé encore à la porte (la capture rejoue le paiement)
DoorPayment::withoutGlobalScopes()->where('order_id', $order->id)->delete();

// Deux appels lus dans le journal du téléphone : un sans réponse, un décroché
OrderCall::withoutGlobalScopes()->where('order_id', $order->id)->delete();
app(CallProofs::class)->record($koffi, $order, [
    ['phone' => $order->recipient_phone, 'started_at' => now()->subMinutes(14)->toIso8601String(), 'duration' => 0, 'verified' => true],
    ['phone' => $order->recipient_phone, 'started_at' => now()->subMinutes(5)->toIso8601String(), 'duration' => 42, 'verified' => true],
]);

// Un échec « injoignable » du jour, sans aucun appel : ce que montre la fiche de la course à l'agence
$silent = Order::withoutGlobalScopes()->where('company_id', $company->id)->where('status', OrderStatus::DeliveryFailed->value)
    ->whereHas('events', fn ($q) => $q->whereHas('incidentReason', fn ($r) => $r->whereIn('code', ['unreachable', 'absent'])))
    ->latest('id')->first();

echo "ORDER_PRO={$order->id} ORDER_SANS_APPEL=".($silent?->id ?? '')."\n";

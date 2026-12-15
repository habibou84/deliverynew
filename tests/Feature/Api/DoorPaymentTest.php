<?php

namespace Tests\Feature\Api;

use App\Jobs\AlertDoorPayment;
use App\Models\CashCollection;
use App\Models\DoorPayment;
use App\Models\Order;
use App\Models\Plan;
use App\Notifications\DoorPaymentToCheck;
use App\Notifications\GatewayPhoneAlert;
use App\Services\Payments\DoorPayments;
use App\Services\Payments\GatewayHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\Concerns\SignsGatewayRequests;
use Tests\TestCase;

/**
 * Paiement Wave à la porte : QR code du compte de l'agence, confirmé par la notification de Wave Business.
 */
class DoorPaymentTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase, SignsGatewayRequests;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Carbon::setTestNow('2026-12-06 08:40:00');
        $this->company->update(['wave_door_link' => 'https://pay.wave.com/m/M_ci_agence/c/ci/']);
        Sanctum::actingAs($this->admin);
        $code = $this->postJson('/api/v1/door-payments/gateway')->assertOk()->json('data.code');
        $this->assertStringContainsString('/api/webhooks/wave-notifications#', $code);
        $this->token = explode('#', $code)[1];
    }

    /** Course partie en livraison avec le livreur B */
    private function out(array $data = []): Order
    {
        $order = $this->createOrder($data);
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'pickup', 'courier_id' => $this->courierA->id]);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'delivery', 'courier_id' => $this->courierB->id]);
        Sanctum::actingAs($this->courierA->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'picked_up'])->assertOk();
        Sanctum::actingAs($this->courierB->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'out_for_delivery'])->assertOk();

        return $order->fresh();
    }

    private function wave(string $text, ?string $token = null)
    {
        return $this->withToken($token ?? $this->token)->postJson('/api/webhooks/wave-notifications', ['text' => $text, 'key' => md5($text)]);
    }

    public function test_the_client_pays_at_the_door_and_the_payment_is_confirmed_alone(): void
    {
        $order = $this->out(['items_amount' => 12000]);
        $amount = (int) $order->cod_amount;

        // Le livreur affiche le QR code : lien de l'agence avec le montant
        $payment = $this->postJson("/api/v1/orders/{$order->id}/door-payment")->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.automatic', true)->json('data');
        $this->assertSame("https://pay.wave.com/m/M_ci_agence/c/ci/?amount={$amount}", $payment['link']);

        // Un autre montant ne confirme rien
        $this->wave('Paiement reçu: Awa Koné (0700000001) a payé 500F le 06/12/2026 08h41.')->assertOk()->assertJsonPath('data.outcome', 'unmatched');
        Sanctum::actingAs($this->courierB->user);
        $this->getJson("/api/v1/orders/{$order->id}/door-payment")->assertJsonPath('data.status', 'pending');

        // Le bon montant, payé par un autre numéro que celui du client : confirmé (envoyé deux fois, compté une fois)
        $text = "Paiement reçu: Awa Koné (0700000001) a payé {$amount}F le 06/12/2026 08h41.";
        $this->wave($text)->assertOk()->assertJsonPath('data.outcome', 'matched');
        $this->wave($text)->assertOk()->assertJsonPath('data.outcome', 'matched');
        Sanctum::actingAs($this->courierB->user);
        $this->getJson("/api/v1/orders/{$order->id}/door-payment")->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.payer_name', 'Awa Koné')->assertJsonPath('data.reference', 'WAVE-'.$payment['id']);

        // Livré avec cette référence : validé d'office à la caisse, rien à la charge du livreur
        $this->postJson("/api/v1/orders/{$order->id}/status", [
            'status' => 'delivered', 'delivery_code' => $order->delivery_code, 'collected_amount' => $amount,
            'payment_method' => 'wave', 'received_by_company' => true, 'transaction_ref' => 'WAVE-'.$payment['id'],
        ])->assertOk();
        $collection = CashCollection::sole();
        $this->assertTrue($collection->received_by_company);
        $this->assertNotNull($collection->company_confirmed_at);

        // Le dispatch le voit sur la course ; l'e-commerçant non
        Sanctum::actingAs($this->dispatcher);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.door_payment.reference', 'WAVE-'.$payment['id']);
        Sanctum::actingAs($this->merchantUser);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonMissingPath('data.door_payment');
    }

    public function test_a_reference_without_a_confirmed_payment_still_waits_for_the_cash_desk(): void
    {
        $order = $this->out();
        $id = $this->postJson("/api/v1/orders/{$order->id}/door-payment")->assertCreated()->json('data.id');

        $this->postJson("/api/v1/orders/{$order->id}/status", [
            'status' => 'delivered', 'delivery_code' => $order->delivery_code, 'collected_amount' => $order->cod_amount,
            'payment_method' => 'wave', 'received_by_company' => true, 'transaction_ref' => 'WAVE-'.$id,
        ])->assertOk();
        $this->assertNull(CashCollection::sole()->company_confirmed_at);
    }

    public function test_two_courses_of_the_same_amount_need_the_clients_number(): void
    {
        $a = $this->out(['recipient_phone' => '0707070707']);
        $b = $this->out(['recipient_phone' => '0708080808']);
        $amount = (int) $a->cod_amount;
        $this->postJson("/api/v1/orders/{$a->id}/door-payment")->assertCreated();
        $this->postJson("/api/v1/orders/{$b->id}/door-payment")->assertCreated();

        // Numéro inconnu : personne n'est confirmé
        $this->wave("Paiement reçu: X (0700000001) a payé {$amount}F le 06/12/2026 08h41.")->assertJsonPath('data.outcome', 'ambiguous');
        $this->assertSame(0, DoorPayment::where('status', 'received')->count());

        // Numéro du client de la seconde course : c'est elle
        $this->wave("Paiement reçu: Y (0708080808) a payé {$amount}F le 06/12/2026 08h42.")->assertJsonPath('data.outcome', 'matched');
        $this->assertSame($b->id, DoorPayment::where('status', 'received')->sole()->order_id);
    }

    public function test_the_agency_is_told_when_its_payment_phone_goes_wrong(): void
    {
        Notification::fake();
        $health = app(GatewayHealth::class);
        $beat = fn (array $data) => $this->withToken($this->token)->postJson('/api/webhooks/wave-notifications', ['heartbeat' => true, ...$data])
            ->assertOk()->assertJsonPath('data.outcome', 'heartbeat');

        $beat(['battery' => 90, 'charging' => true, 'listener' => true, 'sms' => true, 'version' => '2.0']);
        $this->assertSame(0, $health->watch());
        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/companies/{$this->company->id}")->assertJsonPath('data.wave_gateway.health.monitored', true)->assertJsonPath('data.wave_gateway.health.sms', true);

        // Accès aux notifications retiré : cloche et e-mail des administrateurs de l'agence
        $beat(['battery' => 90, 'charging' => true, 'listener' => false]);
        $this->assertSame(1, $health->watch());
        Notification::assertSentTo($this->admin, GatewayPhoneAlert::class, fn (GatewayPhoneAlert $n, array $channels) => in_array('mail', $channels, true)
            && str_contains($n->toArray($this->admin)['body'], 'accès aux notifications') && $n->toArray($this->admin)['href'] === '/admin/reglages/courses');
        Notification::assertNotSentTo($this->dispatcher, GatewayPhoneAlert::class);

        // Téléphone éteint, puis de retour
        Carbon::setTestNow(now()->addMinutes(GatewayHealth::SILENT_MINUTES + 1));
        $this->assertSame(1, $health->watch());
        $beat(['battery' => 90, 'charging' => true, 'listener' => true]);
        $this->assertSame(1, $health->watch());
        $this->assertSame(0, $health->watch());

        // Autre téléphone relié : on repart de zéro
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/door-payments/gateway')->assertOk()->assertJsonPath('data.health.monitored', false);
    }

    public function test_the_courier_says_the_client_paid_and_the_cash_desk_answers(): void
    {
        Notification::fake();
        Queue::fake();
        $door = app(DoorPayments::class);
        $beat = fn () => $this->withToken($this->token)->postJson('/api/webhooks/wave-notifications', ['heartbeat' => true, 'battery' => 90, 'charging' => true, 'listener' => true])->assertOk();
        $order = $this->out(['items_amount' => 12000]);

        // « Le client a payé mais rien ne s'affiche » : une minute est laissée à la confirmation automatique
        Sanctum::actingAs($this->courierB->user);
        $id = $this->postJson("/api/v1/orders/{$order->id}/door-payment")->assertCreated()->assertJsonPath('data.claimed_at', null)->json('data.id');
        $this->postJson("/api/v1/orders/{$order->id}/door-payment/claim")->assertOk()->assertJsonPath('data.claimed_at', fn ($v) => $v !== null);
        $this->postJson("/api/v1/orders/{$order->id}/door-payment/claim")->assertOk();
        Queue::assertPushed(AlertDoorPayment::class, 1);
        Queue::assertPushed(AlertDoorPayment::class, fn (AlertDoorPayment $job) => $job->paymentId === $id && $job->delay !== null);
        Notification::assertSentTimes(DoorPaymentToCheck::class, 0);
        $beat()->assertJsonPath('data.alarms', []);

        // Toujours rien : cloche et e-mail des administrateurs, une fois ; le téléphone des paiements sonne
        Carbon::setTestNow(now()->addMinute());
        $door->alertIfStillPending($id);
        $door->alertIfStillPending($id);
        Notification::assertSentToTimes($this->admin, DoorPaymentToCheck::class, 1);
        Notification::assertSentTo($this->admin, DoorPaymentToCheck::class, fn (DoorPaymentToCheck $n, array $channels) => in_array('mail', $channels, true)
            && str_contains($n->toArray($this->admin)['title'], 'Paiement Wave à vérifier') && str_contains($n->toArray($this->admin)['body'], $order->tracking_code)
            && $n->toArray($this->admin)['severity'] === 'alert');
        Notification::assertNotSentTo($this->courierB->user, DoorPaymentToCheck::class);
        $beat()->assertJsonCount(1, 'data.alarms')->assertJsonPath('data.alarms.0.id', "d{$id}")->assertJsonPath('data.alarms.0.title', 'Paiement Wave à vérifier');

        // Relances : 3 minutes, puis seulement la dernière due
        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame(1, $door->remindDue());
        $this->assertSame(0, $door->remindDue());
        Carbon::setTestNow(now()->addMinutes(8));
        $this->assertSame(1, $door->remindDue());
        Notification::assertSentTo($this->admin, DoorPaymentToCheck::class, fn (DoorPaymentToCheck $n) => $n->reminder === 3 && str_starts_with($n->title(), '⏰ Rappel 3'));

        // La caisse : le paiement à vérifier, puis « Reçu » ; l'écran du livreur passe au vert, plus de relance ni de sonnerie
        Sanctum::actingAs($this->courierB->user);
        $this->getJson('/api/v1/door-payments/pending')->assertForbidden();
        $this->postJson("/api/v1/door-payments/{$id}/decide", ['decision' => 'received'])->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/door-payments/pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.order.tracking_code', $order->tracking_code)->assertJsonPath('data.0.courier', $this->courierB->user->name);
        $this->postJson("/api/v1/door-payments/{$id}/decide", ['decision' => 'received'])->assertOk()->assertJsonPath('data.status', 'received');
        $this->getJson('/api/v1/door-payments/pending')->assertJsonCount(0, 'data');
        $payment = DoorPayment::withoutGlobalScopes()->find($id);
        $this->assertSame([$this->admin->id, true], [$payment->decided_by, $payment->paid_at !== null]);
        Sanctum::actingAs($this->courierB->user);
        $this->getJson("/api/v1/orders/{$order->id}/door-payment")->assertJsonPath('data.status', 'received')->assertJsonPath('data.reference', "WAVE-{$id}");
        Carbon::setTestNow(now()->addMinutes(10));
        $this->assertSame(0, $door->remindDue());
        $beat()->assertJsonPath('data.alarms', []);
    }

    public function test_the_payment_phone_answers_not_received_and_without_a_phone_the_agency_is_told_at_once(): void
    {
        Notification::fake();
        Queue::fake();
        $door = app(DoorPayments::class);
        $order = $this->out(['items_amount' => 12000]);
        Sanctum::actingAs($this->courierB->user);
        $id = $this->postJson("/api/v1/orders/{$order->id}/door-payment")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/orders/{$order->id}/door-payment/claim")->assertOk();
        Carbon::setTestNow(now()->addMinutes(2));
        // La tâche différée s'est perdue : le planificateur rattrape la première alerte
        $this->assertSame(1, $door->remindDue());

        // Réponse sur le téléphone des paiements : le jeton d'une autre agence ou un mauvais numéro ne décident rien
        // (le téléphone signe ses envois et demande le code choisi à sa mise en route)
        $decide = fn (string $what, ?string $token = null, string $pin = '4821') => $this->gatewayPost($token ?? $this->token, ['decide' => $what, 'decision' => 'missing', 'pin' => $pin]);
        $this->gatewayPost($this->token, ['set_pin' => '4821'])->assertOk();
        $decide("d{$id}", 'faux')->assertUnauthorized();
        $decide("p{$id}")->assertNotFound();
        $decide('d999999')->assertNotFound();
        $decide("d{$id}", null, '0000')->assertForbidden();
        $decide("d{$id}")->assertOk()->assertJsonPath('data.outcome', 'decided')->assertJsonPath('data.status', 'missing');
        $this->assertNull($this->company->fresh()->toArray()['wave_gateway_pin'] ?? null);

        // Le livreur le voit et peut redemander le paiement
        Sanctum::actingAs($this->courierB->user);
        $this->getJson("/api/v1/orders/{$order->id}/door-payment")->assertJsonPath('data.status', 'missing');
        $again = $this->postJson("/api/v1/orders/{$order->id}/door-payment")->assertCreated()->json('data.id');
        $this->assertNotSame($id, $again);

        // Aucun téléphone relié : l'agence est prévenue dès la déclaration du livreur
        Sanctum::actingAs($this->admin);
        $this->deleteJson('/api/v1/door-payments/gateway')->assertOk();
        Notification::fake();
        Sanctum::actingAs($this->courierB->user);
        $this->postJson("/api/v1/orders/{$order->id}/door-payment/claim")->assertOk();
        Notification::assertSentToTimes($this->admin, DoorPaymentToCheck::class, 1);

        // Course livrée entre-temps (référence saisie à la main) : plus de relance, la caisse vérifie comme avant
        Order::withoutGlobalScopes()->whereKey($order->id)->update(['status' => 'delivered']);
        Carbon::setTestNow(now()->addMinutes(5));
        $this->assertSame(0, $door->remindDue());
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/door-payments/pending')->assertJsonCount(0, 'data');
    }

    public function test_it_is_a_module_with_its_own_phone_code(): void
    {
        $order = $this->out();

        // Mauvais code : refusé ; « Essayer la liaison » : le téléphone est vu
        $this->wave('x', 'ag0_'.str_repeat('a', 48))->assertUnauthorized();
        $this->withToken($this->token)->postJson('/api/webhooks/wave-notifications', ['test' => true])->assertOk()->assertJsonPath('data.outcome', 'test');
        $this->assertNotNull($this->company->fresh()->wave_gateway_seen_at);

        // Seul l'administrateur relie ou délie le téléphone
        Sanctum::actingAs($this->dispatcher);
        $this->postJson('/api/v1/door-payments/gateway')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/companies/{$this->company->id}")->assertOk()
            ->assertJsonPath('data.door_payment', true)->assertJsonPath('data.wave_gateway.linked', true)->assertJsonMissingPath('data.wave_gateway_token');
        $this->deleteJson('/api/v1/door-payments/gateway')->assertOk()->assertJsonPath('data.linked', false);
        $this->wave('x')->assertUnauthorized();

        // Formule sans le module : pas proposé au livreur
        $this->company->forceFill(['plan_id' => Plan::create(['name' => 'Sans', 'price_monthly' => 1000, 'features' => []])->id])->save();
        Sanctum::actingAs($this->courierB->user->fresh());
        $this->postJson("/api/v1/orders/{$order->id}/door-payment")->assertStatus(422);
    }

    /** SMS d'Orange Money reçu sur le téléphone de l'agence */
    private function orange(int $amount, string $ref, string $sender = 'OrangeMoney', string $from = 'KONAN 0711662613')
    {
        $text = "Transfert de {$amount}.00F recu de {$from}. Ref :{$ref}. Solde : 16248.15F. Vos transferts et paiements sont a 0F. OMCI vous remercie.";

        return $this->withToken($this->token)->postJson('/api/webhooks/wave-notifications', ['text' => $text, 'title' => $sender, 'key' => uniqid()]);
    }

    public function test_the_client_pays_by_orange_money_with_the_fee_and_the_sms_confirms(): void
    {
        $this->company->update(['orange_door_number' => '0707000000', 'orange_door_fee_percent' => 1]);
        $order = $this->out(['items_amount' => 12000]);
        $amount = (int) $order->cod_amount;
        $fee = (int) ceil($amount / 100);
        Sanctum::actingAs($this->courierB->user);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.company.door_payment_methods', ['wave', 'orange_money']);

        // Le livreur montre le numéro de l'agence et le montant à envoyer, frais compris
        $payment = $this->postJson("/api/v1/orders/{$order->id}/door-payment", ['method' => 'orange_money'])->assertCreated()
            ->assertJsonPath('data.method', 'orange_money')->assertJsonPath('data.link', null)
            ->assertJsonPath('data.fee', $fee)->assertJsonPath('data.amount_to_send', $amount + $fee)->json('data');
        $this->assertSame('07 07 00 00 00', $payment['number']);
        // Rouvrir l'écran garde la même demande
        $this->postJson("/api/v1/orders/{$order->id}/door-payment", ['method' => 'orange_money'])->assertJsonPath('data.id', $payment['id']);

        // Sans les frais, d'un expéditeur qui n'est pas Orange Money, ou un vieux SMS : rien n'est confirmé
        $this->orange($amount, 'PP261206.0841.A00001')->assertOk()->assertJsonPath('data.outcome', 'unmatched');
        $this->orange($amount + $fee, 'PP261206.0841.A00002', '+2250700000009')->assertOk()->assertJsonPath('data.outcome', 'ignored');
        $this->orange($amount + $fee, 'PP261205.0841.A00003')->assertOk()->assertJsonPath('data.outcome', 'unmatched');
        Sanctum::actingAs($this->courierB->user);
        $this->getJson("/api/v1/orders/{$order->id}/door-payment")->assertJsonPath('data.status', 'pending');

        // Le bon montant : confirmé ; la même référence renvoyée ne compte qu'une fois
        $this->orange($amount + $fee, 'PP261206.0841.A55291')->assertOk()->assertJsonPath('data.outcome', 'matched');
        $this->orange($amount + $fee, 'PP261206.0841.A55291')->assertOk()->assertJsonPath('data.outcome', 'matched');
        Sanctum::actingAs($this->courierB->user);
        $this->getJson("/api/v1/orders/{$order->id}/door-payment")->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.payer_name', 'KONAN')->assertJsonPath('data.provider_ref', 'PP261206.0841.A55291')
            ->assertJsonPath('data.reference', 'OM-'.$payment['id']);

        // Livré : validé d'office à la caisse, en Orange Money
        $this->postJson("/api/v1/orders/{$order->id}/status", [
            'status' => 'delivered', 'delivery_code' => $order->delivery_code, 'collected_amount' => $amount,
            'payment_method' => 'orange_money', 'received_by_company' => true, 'transaction_ref' => 'OM-'.$payment['id'],
        ])->assertOk();
        $collection = CashCollection::sole();
        $this->assertNotNull($collection->company_confirmed_at);
        Sanctum::actingAs($this->dispatcher);
        $this->assertStringContainsString('Paiement Orange Money de', $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->json('data.door_payment.summary'));
    }

    public function test_orange_money_alone_and_a_wave_notification_does_not_confirm_an_orange_request(): void
    {
        $this->company->update(['wave_door_link' => null, 'orange_door_number' => '0707000000']);
        $order = $this->out(['items_amount' => 12000]);
        $amount = (int) $order->cod_amount;
        Sanctum::actingAs($this->courierB->user);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.company.door_payment_methods', ['orange_money']);
        $this->postJson("/api/v1/orders/{$order->id}/door-payment", ['method' => 'wave'])->assertStatus(422);
        // Sans préciser : le seul moyen réglé
        $this->postJson("/api/v1/orders/{$order->id}/door-payment")->assertCreated()->assertJsonPath('data.method', 'orange_money')->assertJsonPath('data.fee', 0);

        $this->wave("Paiement reçu: Awa Koné (0700000001) a payé {$amount}F le 06/12/2026 08h41.")->assertOk()->assertJsonPath('data.outcome', 'unmatched');
        // SMS envoyé par le numéro court d'Orange Money
        $this->orange($amount, 'PP261206.0841.C11111', '+454')->assertOk()->assertJsonPath('data.outcome', 'matched');
    }
}

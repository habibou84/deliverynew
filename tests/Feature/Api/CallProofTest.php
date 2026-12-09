<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\OrderCall;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Preuve d'appel : les appels du livreur vers les numéros de la course, notés par l'application.
 */
class CallProofTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Carbon::setTestNow('2026-11-23 10:00:00');
    }

    /** Course confiée au livreur B pour la livraison */
    private function assigned(): Order
    {
        $order = $this->createOrder();
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'delivery', 'courier_id' => $this->courierB->id])->assertOk();
        Sanctum::actingAs($this->courierB->user);

        return $order->fresh();
    }

    public function test_a_tap_is_noted_then_completed_by_the_phone_call_log(): void
    {
        $order = $this->assigned();

        // Appui sur « Appeler » : noté, durée inconnue ; un second appui dans la foulée ne fait pas doublon
        $tap = ['phone' => '+2250707070707', 'started_at' => '2026-11-23T10:00:00Z', 'verified' => false];
        $this->postJson("/api/v1/orders/{$order->id}/calls", ['calls' => [$tap]])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.verified', false)->assertJsonPath('data.0.answered', null);
        $this->postJson("/api/v1/orders/{$order->id}/calls", ['calls' => [$tap]])->assertOk()->assertJsonCount(1, 'data');

        // Journal du téléphone : le même appel avec sa durée, un autre sans réponse, et un numéro étranger à la course
        $log = [
            ['phone' => '07 07 07 07 07', 'started_at' => '2026-11-23T10:00:20Z', 'duration' => 42, 'verified' => true],
            ['phone' => '0707070707', 'started_at' => '2026-11-23T09:40:00Z', 'duration' => 0, 'verified' => true],
            ['phone' => '0102030405', 'started_at' => '2026-11-23T09:50:00Z', 'duration' => 300, 'verified' => true],
        ];
        $this->postJson("/api/v1/orders/{$order->id}/calls", ['calls' => $log])->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.answered', true)->assertJsonPath('data.0.duration_seconds', 42)->assertJsonPath('data.0.party', 'recipient')
            ->assertJsonPath('data.1.answered', false);
        // Relu une seconde fois : rien de plus
        $this->postJson("/api/v1/orders/{$order->id}/calls", ['calls' => $log])->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(2, OrderCall::count());

        // Le livreur et le dispatch voient les appels sur la course ; pas l'e-commerçant
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonCount(2, 'data.calls');
        Sanctum::actingAs($this->dispatcher);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.calls.0.by', $this->courierB->user->name);
        Sanctum::actingAs($this->merchantUser);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonMissingPath('data.calls');
        $this->postJson("/api/v1/orders/{$order->id}/calls", ['calls' => [$tap]])->assertForbidden();
    }

    public function test_it_is_a_module_and_only_for_the_courier_of_the_order(): void
    {
        $order = $this->assigned();
        $call = ['phone' => '0707070707', 'started_at' => '2026-11-23T10:00:00Z', 'duration' => 10, 'verified' => true];

        // Un autre livreur ne voit pas la course
        Sanctum::actingAs($this->courierA->user);
        $this->postJson("/api/v1/orders/{$order->id}/calls", ['calls' => [$call]])->assertForbidden();

        // Formule sans le module : rien n'est gardé ni montré
        $this->company->forceFill(['plan_id' => Plan::create(['name' => 'Sans', 'price_monthly' => 1000, 'features' => []])->id])->save();
        Sanctum::actingAs($this->courierB->user->fresh());
        $this->postJson("/api/v1/orders/{$order->id}/calls", ['calls' => [$call]])->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonMissingPath('data.calls');
        $this->assertSame(0, OrderCall::count());
    }
}

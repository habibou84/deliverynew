<?php

namespace Tests\Feature\Api;

use App\Models\IncidentReason;
use App\Models\Order;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Statistiques › Surveillance : ce que chaque livreur déclare, comparé à ce que l'application a constaté.
 */
class CourierWatchTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Carbon::setTestNow('2026-11-23 10:00:00');
    }

    /** Course partie en livraison avec le livreur B */
    private function out(): Order
    {
        $order = $this->createOrder();
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'pickup', 'courier_id' => $this->courierA->id]);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'delivery', 'courier_id' => $this->courierB->id]);
        Sanctum::actingAs($this->courierA->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'picked_up'])->assertOk();
        Sanctum::actingAs($this->courierB->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'out_for_delivery'])->assertOk();

        return $order->fresh();
    }

    private function unreachable(Order $order): void
    {
        $reason = IncidentReason::availableTo($this->company->id)->where('code', 'unreachable')->firstOrFail();
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivery_failed', 'incident_reason_id' => $reason->id])->assertOk();
    }

    public function test_it_flags_unreachable_clients_never_called_and_money_on_the_couriers_phone(): void
    {
        // Deux clients « injoignables » sans appel, un troisième appelé avant
        $this->unreachable($this->out());
        $this->unreachable($this->out());
        $called = $this->out();
        $this->postJson("/api/v1/orders/{$called->id}/calls", ['calls' => [['phone' => '0707070707', 'started_at' => now()->subMinute()->toIso8601String(), 'duration' => 0, 'verified' => true]]])->assertOk();
        $this->unreachable($called);

        // Trois livraisons payées par mobile money sur son propre téléphone
        foreach (range(1, 3) as $i) {
            $order = $this->out();
            $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivered', 'delivery_code' => $order->delivery_code, 'collected_amount' => $order->cod_amount, 'payment_method' => 'wave'])->assertOk();
        }

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/watch?from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertJsonPath('data.call_proof', true)
            ->assertJsonPath('data.totals.flagged', 1)
            ->assertJsonPath('data.totals.unreachable', 3)
            ->assertJsonPath('data.totals.unreachable_no_call', 2)
            ->assertJsonPath('data.totals.mobile_own_phone', 3)
            ->json('data');

        $first = $data['couriers'][0];
        $this->assertSame($this->courierB->id, $first['id']);
        $this->assertSame(1, $first['calls']);
        $this->assertEquals(0, $first['answered_rate']);
        $this->assertCount(2, $first['signals']);
        $this->assertStringContainsString('2 clients déclarés injoignables', $first['signals'][0]['text']);
        $this->assertStringContainsString('1 livreur(s)', $data['highlights'][0]);

        // Le dispatcher sans accès aux finances ne voit pas cet onglet
        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/stats/watch')->assertForbidden();
    }

    public function test_it_is_a_module(): void
    {
        $this->company->forceFill(['plan_id' => Plan::create(['name' => 'Sans', 'price_monthly' => 1000, 'features' => []])->id])->save();
        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/v1/stats/watch')->assertForbidden();
    }
}

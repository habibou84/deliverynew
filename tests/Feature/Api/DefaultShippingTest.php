<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\Order;
use App\Models\Zone;
use App\Services\Zones\StandardZones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Jibiat\Socle\Contract\Contract;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Expédition par défaut : une zone « Expédition » d'office, la ville de destination sur la course ; les villes lointaines
 * passent par l'expédition (Grand-Bassam reste en livraison directe).
 */
class DefaultShippingTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        app(StandardZones::class)->sync($this->company);
    }

    private function shippingZone(): Zone
    {
        return Zone::where('default_shipping', true)->sole();
    }

    public function test_every_company_gets_one_shipping_zone_and_far_cities_go_through_it(): void
    {
        app(StandardZones::class)->sync($this->company);

        $zone = $this->shippingZone();
        $this->assertTrue($zone->is_shipping && $zone->is_active);
        $this->assertFalse($zone->is_pickup);
        $this->assertFalse(Zone::where('place_code', 'bouake')->sole()->is_active);
        $this->assertTrue(Zone::where('place_code', 'grand-bassam')->sole()->is_active);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/shipping-cities')->assertOk()->assertJsonFragment(['Bouaké'])->assertJsonMissing(['Abidjan']);
        $this->deleteJson("/api/v1/zones/{$zone->id}")->assertUnprocessable();
        $this->patchJson("/api/v1/zones/{$zone->id}", ['name' => 'Autre nom', 'is_active' => false])->assertOk();
        $this->assertSame(StandardZones::SHIPPING_NAME, $zone->fresh()->name);
        $this->assertFalse($zone->fresh()->is_active);
    }

    public function test_the_destination_city_is_kept_on_the_course(): void
    {
        $this->rule($this->grid, $this->cocody, $this->shippingZone(), 2000);
        Sanctum::actingAs($this->merchantUser);

        $id = $this->postJson('/api/v1/orders', [
            'recipient_name' => 'Awa', 'recipient_phone' => '0707070707', 'delivery_zone_id' => $this->shippingZone()->id,
            'delivery_address' => 'Gare de Bouaké', 'items_amount' => 10000, 'fee_payer' => 'merchant', 'shipping_city' => 'Bouaké',
        ])->assertCreated()->assertJsonPath('data.is_shipping', true)->assertJsonPath('data.shipping.city', 'Bouaké')
            ->assertJsonPath('data.amounts.delivery_fee', 2000)->json('data.id');

        Sanctum::actingAs($this->dispatcher);
        $this->patchJson("/api/v1/orders/{$id}", ['shipping_city' => 'Daloa'])->assertOk()->assertJsonPath('data.shipping.city', 'Daloa');
        $this->assertSame('Daloa', Order::find($id)->shipping_city);
    }

    public function test_the_public_api_ships_to_another_city_without_naming_a_zone(): void
    {
        $this->rule($this->grid, $this->cocody, $this->shippingZone(), 2000);
        [, $key] = ApiKey::issue($this->merchant, 'Jibiat Marchand', ['orders:read', 'orders:write'], $this->merchantUser);
        $api = fn (string $method, string $uri, array $data = []) => $this->json($method, '/api/public/v1/'.$uri, $data, ['Authorization' => 'Bearer '.$key, 'Idempotency-Key' => (string) Str::uuid()]);
        $base = ['recipient_name' => 'Awa', 'recipient_phone' => '0707070707', 'delivery_address' => 'Gare UTB', 'items_amount' => 10000, 'fee_payer' => 'merchant'];

        // Ville donnée : la zone « Expédition » de l'entreprise, la course jusqu'à la gare au prix de cette zone
        $created = $api('POST', 'orders', [...$base, 'shipping_city' => 'Bouaké'])->assertCreated()
            ->assertJsonPath('data.delivery.is_shipping', true)->assertJsonPath('data.delivery.shipping.city', 'Bouaké')
            ->assertJsonPath('data.delivery.zone_id', $this->shippingZone()->id)->assertJsonPath('data.amounts.delivery_fee', 2000);
        $this->assertSame([], Contract::validate('order-response', $created->json()));

        // Lieu d'une ville non livrée directement et non desservie : expédition vers cette ville, d'elle-même
        $api('POST', 'orders', [...$base, 'delivery_place' => 'daloa'])->assertCreated()
            ->assertJsonPath('data.delivery.is_shipping', true)->assertJsonPath('data.delivery.shipping.city', 'Daloa');

        // La ville se corrige tant que le colis n'est pas parti
        $api('PATCH', 'orders/'.$created->json('data.tracking_code'), ['shipping_city' => 'Korhogo'])->assertOk()
            ->assertJsonPath('data.delivery.shipping.city', 'Korhogo');

        // Lieu desservi : livraison ordinaire, la ville donnée ne change pas la zone
        $local = $api('POST', 'orders', [...$base, 'delivery_zone_id' => $this->yopougon->id])->assertCreated()
            ->assertJsonPath('data.delivery.is_shipping', false)->assertJsonPath('data.delivery.shipping', null);
        $this->assertSame([], Contract::validate('order-response', $local->json()));

        // Expédition fermée par l'entreprise : le lieu n'est pas desservi, comme avant
        $this->shippingZone()->update(['is_active' => false]);
        $api('POST', 'orders', [...$base, 'delivery_place' => 'daloa'])->assertJsonValidationErrors('delivery_place');
        $api('POST', 'orders', [...$base, 'shipping_city' => 'Bouaké'])->assertJsonValidationErrors('delivery_zone_id');
    }
}

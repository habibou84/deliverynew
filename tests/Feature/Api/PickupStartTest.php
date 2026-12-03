<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Point de départ des courses : le lieu habituel du marchand par défaut ; choisi la première fois s'il n'en a pas de
 * reconnu, et gardé ensuite.
 */
class PickupStartTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
    }

    private function order(User $user, array $data = [])
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/orders', [
            'recipient_phone' => '07 07 07 07 07',
            'delivery_zone_id' => $this->yopougon->id,
            'items_amount' => 5000,
            'fee_payer' => 'recipient',
            ...$data,
        ]);
    }

    public function test_first_pickup_place_becomes_the_merchant_default(): void
    {
        $this->merchant->forceFill(['pickup_zone_id' => null, 'pickup_address' => null])->save();

        $this->order($this->merchantUser, ['pickup_zone_id' => $this->cocody->id, 'pickup_address' => 'Face pharmacie'])
            ->assertCreated()
            ->assertJsonPath('data.pickup.zone_id', $this->cocody->id);

        $this->merchant->refresh();
        $this->assertSame($this->cocody->id, $this->merchant->pickup_zone_id);
        $this->assertSame('Face pharmacie', $this->merchant->pickup_address);

        // La course suivante en part sans rien indiquer
        $this->order($this->merchantUser)->assertCreated()->assertJsonPath('data.pickup.zone_id', $this->cocody->id);
    }

    public function test_place_no_longer_served_is_replaced_by_the_new_choice(): void
    {
        $this->plateau->update(['is_pickup' => false]);
        $this->merchant->forceFill(['pickup_zone_id' => $this->plateau->id, 'pickup_lat' => 5.3, 'pickup_lng' => -4.0])->save();
        $this->assertFalse($this->merchant->hasUsablePickupZone());

        $this->order($this->merchantUser, ['pickup_zone_id' => $this->cocody->id])->assertCreated();

        $this->merchant->refresh();
        $this->assertSame($this->cocody->id, $this->merchant->pickup_zone_id);
        // La position de l'ancien lieu ne correspond plus
        $this->assertNull($this->merchant->pickup_lat);
    }

    public function test_merchant_with_a_known_place_changes_it_for_one_course_only(): void
    {
        $this->assertTrue($this->merchant->hasUsablePickupZone());

        // La case de l'équipe n'a pas d'effet pour le marchand : il change son lieu habituel sur place
        $this->order($this->merchantUser, ['pickup_zone_id' => $this->angre->id, 'save_pickup_as_default' => true])
            ->assertCreated()
            ->assertJsonPath('data.pickup.zone_id', $this->angre->id);

        $this->assertSame($this->cocody->id, $this->merchant->refresh()->pickup_zone_id);
    }

    public function test_staff_can_save_the_pickup_place_as_the_merchant_default(): void
    {
        $this->order($this->admin, ['merchant_id' => $this->merchant->id, 'pickup_zone_id' => $this->angre->id])->assertCreated();
        $this->assertSame($this->cocody->id, $this->merchant->refresh()->pickup_zone_id);

        $this->order($this->admin, [
            'merchant_id' => $this->merchant->id, 'pickup_zone_id' => $this->angre->id,
            'pickup_address' => 'Carrefour Angré', 'save_pickup_as_default' => true,
        ])->assertCreated();

        $this->merchant->refresh();
        $this->assertSame($this->angre->id, $this->merchant->pickup_zone_id);
        $this->assertSame('Carrefour Angré', $this->merchant->pickup_address);
    }

    public function test_staff_choose_the_place_of_a_merchant_without_one(): void
    {
        $this->merchant->forceFill(['pickup_zone_id' => null])->save();

        $this->order($this->admin, ['merchant_id' => $this->merchant->id])
            ->assertUnprocessable()->assertJsonValidationErrors('pickup_zone_id');

        $this->order($this->admin, ['merchant_id' => $this->merchant->id, 'pickup_zone_id' => $this->cocody->id])->assertCreated();
        $this->assertSame($this->cocody->id, $this->merchant->refresh()->pickup_zone_id);
    }
}

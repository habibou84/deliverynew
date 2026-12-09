<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Chemin retour, données et réglages : communes retour du livreur (dans l'ordre du trajet, zones de l'entreprise
 * seulement) et réglages de l'entreprise (essai ou marche, seuil de déclenchement, colis au minimum et au maximum).
 */
class ReturnTripSettingsTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
    }

    public function test_the_return_communes_of_a_courier_keep_the_order_of_the_trip(): void
    {
        Sanctum::actingAs($this->admin);
        $this->assertSame([], $this->getJson("/api/v1/couriers/{$this->courierA->id}")->assertOk()->json('data.return_zone_ids'));

        $trip = [$this->yopougon->id, $this->plateau->id, $this->cocody->id];
        $this->patchJson("/api/v1/couriers/{$this->courierA->id}", ['return_zone_ids' => $trip])
            ->assertOk()->assertJsonPath('data.return_zone_ids', $trip);
        $this->assertSame($trip, $this->courierA->fresh()->return_zone_ids);
        // La fiche du livreur donne les noms, dans l'ordre du trajet
        $this->getJson("/api/v1/couriers/{$this->courierA->id}/profile")->assertOk()
            ->assertJsonPath('data.return_zones', [$this->yopougon->name, $this->plateau->name, $this->cocody->name]);

        // Les communes de départ ne bougent pas quand on change le retour, et inversement
        $this->courierA->zones()->sync([$this->cocody->id => ['is_backup' => false]]);
        $this->patchJson("/api/v1/couriers/{$this->courierA->id}", ['return_zone_ids' => [$this->plateau->id]])->assertOk();
        $this->assertSame([$this->cocody->id], $this->courierA->zones()->pluck('zones.id')->all());

        $this->patchJson("/api/v1/couriers/{$this->courierA->id}", ['return_zone_ids' => []])
            ->assertOk()->assertJsonPath('data.return_zone_ids', []);
        $this->assertNull($this->courierA->fresh()->return_zone_ids);
    }

    public function test_return_communes_must_be_zones_of_the_company_without_duplicates(): void
    {
        Sanctum::actingAs($this->admin);
        $other = $this->zone('Ailleurs', null, Company::factory()->create());

        $this->patchJson("/api/v1/couriers/{$this->courierA->id}", ['return_zone_ids' => [$other->id]])
            ->assertStatus(422)->assertJsonValidationErrors('return_zone_ids.0');
        $this->patchJson("/api/v1/couriers/{$this->courierA->id}", ['return_zone_ids' => [$this->plateau->id, $this->plateau->id]])
            ->assertStatus(422);
    }

    public function test_the_company_settings_of_the_return_trip(): void
    {
        Sanctum::actingAs($this->admin);
        $url = "/api/v1/companies/{$this->company->id}";

        // Par défaut : à l'arrêt, retour à 2 livraisons restantes, 2 colis au minimum, pas de maximum
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.return_trips', 'off')
            ->assertJsonPath('data.return_trips_remaining', 2)
            ->assertJsonPath('data.return_trips_min_parcels', 2)
            ->assertJsonPath('data.return_trips_max_parcels', null);

        $this->patchJson($url, ['return_trips' => 'trial', 'return_trips_remaining' => 0, 'return_trips_min_parcels' => 1, 'return_trips_max_parcels' => 6])
            ->assertOk()
            ->assertJsonPath('data.return_trips', 'trial')
            ->assertJsonPath('data.return_trips_remaining', 0)
            ->assertJsonPath('data.return_trips_min_parcels', 1)
            ->assertJsonPath('data.return_trips_max_parcels', 6);

        $this->patchJson($url, ['return_trips' => 'parfois'])->assertStatus(422);
        $this->patchJson($url, ['return_trips_min_parcels' => 0])->assertStatus(422);
        $this->patchJson($url, ['return_trips_remaining' => 11])->assertStatus(422);
    }
}

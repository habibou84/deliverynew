<?php

namespace Tests\Feature\Api;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\Platform\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/** Étape 5 : le détail d'un module et les fonctionnalités de base se règlent formule par formule */
class FineFeaturesTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->plan = Plan::create([
            'name' => 'Essentiel', 'price_monthly' => 25000, 'included_orders' => 100, 'overage_per_order' => 30,
            'max_couriers' => null, 'features' => ['automation', 'door_payment'],
        ]);
        $this->company->update(['plan_id' => $this->plan->id]);
    }

    private function fresh(): void
    {
        app(Features::class)->forget();
        $this->company->refresh()->unsetRelation('plan');
    }

    public function test_a_detail_follows_its_module_unless_the_plan_says_otherwise(): void
    {
        // Sans réglage : le détail suit son module
        $this->assertTrue($this->company->hasFeature(PlatformFeature::ReturnTrips));
        $this->assertSame('automation', app(Features::class)->state($this->company, PlatformFeature::ReturnTrips)['via']);

        // La formule garde l'assignation automatique mais retire le chemin retour
        $this->plan->update($this->plan->withModes(['return_trips' => Plan::NONE]));
        $this->fresh();
        $this->assertSame(['return_trips'], $this->plan->fresh()->features_off);
        $this->assertFalse($this->company->hasFeature(PlatformFeature::ReturnTrips));
        $this->assertTrue($this->company->hasFeature(PlatformFeature::AutoDelivery));
        $this->assertTrue($this->company->hasFeature(PlatformFeature::Automation));

        // Jibiat peut quand même l'offrir à cette entreprise
        FeatureOverride::create(['company_id' => $this->company->id, 'feature' => 'return_trips', 'state' => FeatureOverride::ON, 'reason' => 'Essai']);
        $this->fresh();
        $this->assertTrue($this->company->hasFeature(PlatformFeature::ReturnTrips));
    }

    public function test_a_plan_can_give_one_detail_without_its_module(): void
    {
        $this->plan->update(['features' => []]);
        $this->plan->update($this->plan->withModes(['door_wave' => Plan::INCLUDED]));
        $this->fresh();

        $this->assertSame(['door_wave'], $this->plan->fresh()->features);
        $this->assertTrue($this->company->hasFeature(PlatformFeature::DoorWave));
        $this->assertFalse($this->company->hasFeature(PlatformFeature::DoorOrange));
        $this->assertFalse($this->company->hasFeature(PlatformFeature::DoorPayment));
        $this->assertTrue($this->company->hasAnyFeature(PlatformFeature::DoorWave, PlatformFeature::DoorOrange));
    }

    public function test_a_plan_can_remove_a_base_feature_and_the_import_route_follows(): void
    {
        Sanctum::actingAs($this->admin);
        $this->assertTrue($this->company->hasFeature(PlatformFeature::OrderImport));

        $this->plan->update($this->plan->withModes(['order_import' => Plan::NONE, 'day_advice' => Plan::NONE]));
        $this->fresh();
        $this->assertFalse($this->company->hasFeature(PlatformFeature::OrderImport));
        $this->assertFalse($this->company->hasFeature(PlatformFeature::DayAdvice));
        $this->postJson('/api/v1/orders/import', [])->assertForbidden();

        // Revenir à la règle : rien n'est gardé dans la formule
        $this->plan->update($this->plan->fresh()->withModes(['order_import' => Plan::INCLUDED, 'day_advice' => Plan::INCLUDED]));
        $this->assertSame([], $this->plan->fresh()->features_off);
    }

    public function test_details_follow_the_switch_and_the_exception_of_their_module(): void
    {
        FeatureOverride::create(['company_id' => $this->company->id, 'feature' => 'automation', 'state' => FeatureOverride::OFF, 'reason' => 'Abus']);
        $this->fresh();
        $this->assertFalse($this->company->hasFeature(PlatformFeature::AutoPickup));
        $this->assertFalse($this->company->hasFeature(PlatformFeature::ReturnTrips));

        // Sans formule : tout est compris, détail compris
        $this->company->update(['plan_id' => null]);
        FeatureOverride::query()->delete();
        $this->fresh();
        $this->assertTrue($this->company->hasFeature(PlatformFeature::AutoPickup));
        $this->assertTrue($this->company->hasFeature(PlatformFeature::DayAdvice));
    }

    public function test_the_console_edits_the_fine_settings_of_a_plan(): void
    {
        $owner = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        Sanctum::actingAs($owner);

        $index = $this->getJson('/api/v1/console/plans')->assertOk();
        $this->assertNotContains('auto_pickup', array_column($index->json('meta.features'), 'key'));
        $fine = collect($index->json('meta.fine'))->keyBy('key');
        $this->assertSame(['inherit', 'included', 'none', 'option'], $fine['return_trips']['modes']);
        $this->assertSame(['included', 'none', 'option'], $fine['day_advice']['modes']);
        $this->assertSame(['none', 'included', 'option'], $fine['whatsapp_qr']['modes']);

        $this->patchJson('/api/v1/console/plans/'.$this->plan->id, [
            'features' => ['automation', 'door_payment'],
            'feature_modes' => ['return_trips' => 'none', 'door_orange' => 'none', 'whatsapp_qr' => 'included', 'day_advice' => 'included', 'auto_pickup' => 'inherit'],
        ])->assertOk()
            ->assertJsonPath('data.feature_modes.return_trips', 'none')
            ->assertJsonPath('data.feature_modes.auto_pickup', 'inherit')
            ->assertJsonPath('data.feature_modes.whatsapp_qr', 'included');

        $plan = $this->plan->fresh();
        $this->assertEqualsCanonicalizing(['automation', 'door_payment', 'whatsapp_qr'], $plan->features);
        $this->assertEqualsCanonicalizing(['return_trips', 'door_orange'], $plan->features_off);

        $this->patchJson('/api/v1/console/plans/'.$this->plan->id, [
            'feature_modes' => ['return_trips' => 'peut-être'],
        ])->assertStatus(422);
    }
}

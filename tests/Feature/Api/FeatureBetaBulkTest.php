<?php

namespace Tests\Feature\Api;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Models\AppOption;
use App\Models\Company;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\Platform\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/** Étape 7 : bêta réservée aux entreprises choisies, actions groupées, filtres de la liste, adoption */
class FeatureBetaBulkTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private User $owner;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->owner = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        $this->other = Company::factory()->create(['name' => 'Autre Express']);
    }

    public function test_a_beta_feature_is_reserved_to_invited_companies(): void
    {
        Sanctum::actingAs($this->owner);
        $this->assertTrue($this->company->hasFeature(PlatformFeature::ReturnTrips));

        $this->putJson('/api/v1/console/features/return_trips', ['mode' => 'beta'])->assertOk();
        $row = collect($this->getJson('/api/v1/console/features')->json('data'))->firstWhere('key', 'return_trips');
        $this->assertTrue($row['beta']);
        $this->assertTrue($row['enabled']);
        $this->assertSame(0, $row['companies']);
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::ReturnTrips));
        $this->assertSame('beta', app(Features::class)->state($this->company, PlatformFeature::ReturnTrips)['source']);
        // Le module lui-même n'est pas touché
        $this->assertTrue($this->company->fresh()->hasFeature(PlatformFeature::AutoDelivery));

        // Invitée : elle seule l'a
        $this->putJson("/api/v1/console/companies/{$this->company->id}/features/return_trips", ['state' => 'on', 'reason' => 'Bêta du chemin retour'])->assertOk();
        $this->assertTrue($this->company->fresh()->hasFeature(PlatformFeature::ReturnTrips));
        $this->assertFalse($this->other->fresh()->hasFeature(PlatformFeature::ReturnTrips));

        // Fin de la bêta : tout le monde selon sa règle ; l'ancien format de l'interrupteur marche toujours
        $this->putJson('/api/v1/console/features/return_trips', ['mode' => 'on'])->assertOk();
        $this->assertTrue($this->other->fresh()->hasFeature(PlatformFeature::ReturnTrips));
        $this->putJson('/api/v1/console/features/return_trips', ['enabled' => false])->assertOk();
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::ReturnTrips));
        $this->putJson('/api/v1/console/features/return_trips', ['mode' => 'peut-être'])->assertStatus(422);
    }

    public function test_one_decision_for_several_companies(): void
    {
        Sanctum::actingAs($this->owner);
        $ids = [$this->company->id, $this->other->id];

        $this->postJson('/api/v1/console/features/whatsapp_qr/companies', ['company_ids' => $ids, 'state' => 'on'])->assertStatus(422);
        $this->postJson('/api/v1/console/features/whatsapp_qr/companies', ['company_ids' => $ids, 'state' => 'on', 'reason' => 'Lot pilote', 'until' => now()->addDays(30)->toDateString()])
            ->assertOk()->assertJsonPath('data.companies', 2);
        $this->assertTrue($this->company->fresh()->hasFeature(PlatformFeature::WhatsAppQr));
        $this->assertTrue($this->other->fresh()->hasFeature(PlatformFeature::WhatsAppQr));
        $this->assertSame(2, FeatureOverride::query()->where('feature', 'whatsapp_qr')->whereNull('ended_at')->count());

        // Règle normale : les exceptions sont terminées, gardées pour l'historique
        $this->postJson('/api/v1/console/features/whatsapp_qr/companies', ['company_ids' => $ids])->assertOk();
        $this->assertFalse($this->other->fresh()->hasFeature(PlatformFeature::WhatsAppQr));
        $this->assertSame(2, FeatureOverride::query()->where('feature', 'whatsapp_qr')->whereNotNull('ended_at')->count());

        // Réservé au Propriétaire
        Sanctum::actingAs(User::factory()->withRole(Role::PlatformSupport)->create(['company_id' => null]));
        $this->postJson('/api/v1/console/features/whatsapp_qr/companies', ['company_ids' => $ids, 'state' => 'on', 'reason' => 'Lot pilote'])->assertForbidden();
    }

    public function test_the_company_list_filters_by_plan_and_feature(): void
    {
        $plan = Plan::create([
            'name' => 'Essentiel', 'price_monthly' => 25000, 'included_orders' => 100, 'overage_per_order' => 30,
            'max_couriers' => null, 'features' => [], 'feature_options' => ['stock' => 5000],
        ]);
        $this->other->update(['plan_id' => $plan->id]);
        AppOption::create(['company_id' => $this->other->id, 'platform' => 'stock', 'status' => AppOption::ACTIVE, 'price' => 5000, 'started_at' => now()]);
        Sanctum::actingAs($this->owner);

        $names = fn (array $query) => array_column($this->getJson('/api/v1/console/companies?'.http_build_query($query))->assertOk()->json('data'), 'name');
        $this->assertSame(['Autre Express'], $names(['plan' => $plan->id]));
        $this->assertNotContains('Autre Express', $names(['plan' => 'none']));
        $this->assertContains($this->company->name, $names(['plan' => 'none']));
        // « Essentiel » n'a pas l'API : l'autre entreprise ne l'a pas, la première (sans formule) l'a
        $this->assertNotContains('Autre Express', $names(['feature' => 'api']));
        $this->assertContains($this->company->name, $names(['feature' => 'api']));
        $this->assertSame(['Autre Express'], $names(['feature' => 'api', 'has' => 0]));

        $meta = $this->getJson('/api/v1/console/companies')->json('meta');
        $this->assertSame('Essentiel', $meta['plans'][0]['name']);
        $this->assertContains('return_trips', array_column($meta['features'], 'key'));

        // Adoption : formules qui l'incluent ou la proposent, options payantes actives et leur revenu
        $stock = collect($this->getJson('/api/v1/console/features')->json('data'))->firstWhere('key', 'stock');
        $this->assertSame(0, $stock['plans_included']);
        $this->assertSame(1, $stock['plans_option']);
        $this->assertSame(1, $stock['paid']);
        $this->assertSame(5000, $stock['paid_revenue']);
    }
}

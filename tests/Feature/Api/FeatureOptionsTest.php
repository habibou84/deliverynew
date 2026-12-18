<?php

namespace Tests\Feature\Api;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Models\AppOption;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\User;
use App\Services\Platform\AppOptions;
use App\Services\Platform\Features;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/** Étape 6 : une formule propose des fonctionnalités en option payante, demandées par l'entreprise, acceptées par Jibiat */
class FeatureOptionsTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private Plan $plan;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->plan = Plan::create([
            'name' => 'Essentiel', 'price_monthly' => 25000, 'included_orders' => 100, 'overage_per_order' => 30,
            'max_couriers' => null, 'features' => ['automation'], 'feature_options' => ['stock' => 5000, 'return_trips' => 2000],
        ]);
        $this->company->update(['plan_id' => $this->plan->id]);
        $this->owner = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
    }

    public function test_an_option_is_requested_accepted_then_stopped(): void
    {
        $this->assertSame(Plan::OPTION, $this->plan->mode(PlatformFeature::Stock));
        $this->assertFalse($this->company->hasFeature(PlatformFeature::Stock));
        // Détail en option : il ne suit plus son module tant que l'option n'est pas prise
        $this->assertFalse($this->company->hasFeature(PlatformFeature::ReturnTrips));
        $this->assertTrue($this->company->hasFeature(PlatformFeature::AutoDelivery));

        Sanctum::actingAs($this->admin);
        $summary = $this->getJson('/api/v1/subscription')->assertOk();
        $this->assertSame(['stock', 'return_trips'], array_column($summary->json('data.options'), 'key'));
        $this->assertSame('available', $summary->json('data.options.0.status'));
        $this->assertSame(5000, $summary->json('data.options.0.price'));

        $this->postJson('/api/v1/subscription/apps/stock')->assertCreated()->assertJsonPath('options.0.status', 'pending');
        $this->postJson('/api/v1/subscription/apps/stock')->assertStatus(422);
        // Pas proposée en option par la formule, ou inconnue
        $this->postJson('/api/v1/subscription/apps/api')->assertStatus(422);
        $this->postJson('/api/v1/subscription/apps/nimporte')->assertNotFound();
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::Stock));

        // La console voit la demande et l'accepte
        Sanctum::actingAs($this->owner);
        $option = AppOption::query()->where('platform', 'stock')->firstOrFail();
        $this->getJson('/api/v1/console/app-options')->assertOk()->assertJsonPath('meta.pending', 1)
            ->assertJsonPath('data.0.label', PlatformFeature::Stock->label())->assertJsonPath('data.0.feature', 'stock');
        $this->postJson("/api/v1/console/app-options/{$option->id}/accept")->assertOk()->assertJsonPath('data.status', 'active');
        $company = $this->company->fresh();
        $this->assertTrue($company->hasFeature(PlatformFeature::Stock));
        $this->assertSame('option', app(Features::class)->state($company, PlatformFeature::Stock)['source']);
        $this->getJson("/api/v1/console/companies/{$company->id}/features")->assertOk();

        // L'entreprise l'arrête : plus d'accès
        Sanctum::actingAs($this->admin);
        $this->deleteJson('/api/v1/subscription/apps/stock')->assertOk()->assertJsonPath('options.0.status', 'available');
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::Stock));
    }

    public function test_an_active_option_is_billed_pro_rata(): void
    {
        $this->company->refresh();
        $first = CarbonImmutable::parse('2027-04-01', $this->company->timezone);
        AppOption::create([
            'company_id' => $this->company->id, 'platform' => 'stock', 'status' => AppOption::ACTIVE, 'price' => 6000,
            'started_at' => $first->addDays(15)->utc(),
        ]);

        $bill = app(AppOptions::class)->billable($this->company, $this->plan, $first, $first->endOfMonth(), PlatformInvoice::MONTHLY);
        $this->assertSame(3000, $bill['amount']);
        $this->assertSame(PlatformFeature::Stock->label(), $bill['lines'][0]['label']);
        $this->assertSame(15, $bill['lines'][0]['days']);

        // La formule n'offre plus l'option : plus rien à facturer, plus d'accès
        $this->plan->update(['feature_options' => null]);
        $this->assertSame(0, app(AppOptions::class)->billable($this->company, $this->plan->fresh(), $first, $first->endOfMonth())['amount']);
        app(Features::class)->forget();
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::Stock));
    }

    public function test_the_console_sets_the_options_of_a_plan(): void
    {
        Sanctum::actingAs($this->owner);
        $this->patchJson('/api/v1/console/plans/'.$this->plan->id, [
            'features' => ['automation', 'stock'],
            'feature_modes' => ['return_trips' => 'inherit', 'door_wave' => 'option', 'day_advice' => 'option'],
            'feature_options' => ['stock' => 5000, 'door_wave' => 1500, 'api' => 8000, 'return_trips' => 2000],
        ])->assertOk()
            ->assertJsonPath('data.feature_options', ['door_wave' => 1500, 'api' => 8000])
            ->assertJsonPath('data.feature_modes.door_wave', 'option')
            ->assertJsonPath('data.feature_modes.return_trips', 'inherit')
            // « En option » sans prix : la ligne revient à sa règle
            ->assertJsonPath('data.feature_modes.day_advice', 'included');

        $plan = $this->plan->fresh();
        $this->assertSame(Plan::INCLUDED, $plan->mode(PlatformFeature::Stock));
        $this->assertSame(Plan::OPTION, $plan->mode(PlatformFeature::Api));

        $this->patchJson('/api/v1/console/plans/'.$this->plan->id, ['feature_options' => ['api' => 0]])->assertStatus(422);
        // Sans le champ, les options restent ; avec un objet vide, elles sont retirées
        $this->patchJson('/api/v1/console/plans/'.$this->plan->id, ['name' => 'Essentiel +'])->assertOk()->assertJsonPath('data.feature_options.api', 8000);
        $this->patchJson('/api/v1/console/plans/'.$this->plan->id, ['feature_options' => []])->assertOk();
        $this->assertNull($this->plan->fresh()->feature_options);
    }
}

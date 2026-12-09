<?php

namespace Tests\Feature\Api;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\FeatureOfferEnding;
use App\Services\Platform\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Console › Fonctionnalités, étape 2 : catalogue et interrupteur général, exceptions par entreprise, fin à la date
 * prévue et rappel avant la fin.
 */
class ConsoleFeaturesTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private User $owner;

    private User $support;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->owner = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        $this->support = User::factory()->withRole(Role::PlatformSupport)->create(['company_id' => null]);
        $plan = Plan::create(['name' => 'Essentiel', 'price_monthly' => 25000, 'features' => ['stock']]);
        $this->company->update(['plan_id' => $plan->id]);
    }

    public function test_owner_reads_the_catalogue_and_switches_a_feature_off_everywhere(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/console/features')->assertOk()
            ->assertJsonCount(count(PlatformFeature::cases()), 'data')->assertJsonPath('meta.companies', 1)
            ->assertJsonPath('data.2.key', 'stock')->assertJsonPath('data.2.enabled', true)->assertJsonPath('data.2.companies', 1)
            ->assertJsonPath('data.3.key', 'shop')->assertJsonPath('data.3.companies', 0);

        $this->putJson('/api/v1/console/features/stock', ['enabled' => false])->assertOk()
            ->assertJsonPath('data.2.enabled', false)->assertJsonPath('data.2.companies', 0);
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::Stock));

        $this->putJson('/api/v1/console/features/stock', ['enabled' => true])->assertOk()->assertJsonPath('data.2.companies', 1);
        $this->putJson('/api/v1/console/features/inconnue', ['enabled' => false])->assertNotFound();

        // L'interrupteur général est réservé au Propriétaire
        Sanctum::actingAs($this->support);
        $this->getJson('/api/v1/console/features')->assertOk();
        $this->putJson('/api/v1/console/features/stock', ['enabled' => false])->assertForbidden();
    }

    public function test_owner_offers_and_cuts_a_feature_for_one_company(): void
    {
        Sanctum::actingAs($this->owner);
        $url = "/api/v1/console/companies/{$this->company->id}/features";

        $this->getJson($url)->assertOk()->assertJsonPath('data.3.key', 'shop')->assertJsonPath('data.3.on', false)->assertJsonPath('data.3.source', 'plan');

        // Le motif est obligatoire, la date ne peut pas être passée
        $this->putJson("{$url}/shop", ['state' => 'on'])->assertJsonValidationErrors('reason');
        $this->putJson("{$url}/shop", ['state' => 'on', 'reason' => 'Essai', 'until' => now()->subDays(2)->toDateString()])->assertJsonValidationErrors('until');

        $until = now($this->company->timezone)->addDays(30)->toDateString();
        $this->putJson("{$url}/shop", ['state' => 'on', 'reason' => 'Essai commercial', 'until' => $until])->assertOk()
            ->assertJsonPath('data.3.on', true)->assertJsonPath('data.3.source', 'offered')->assertJsonPath('data.3.until', $until)
            ->assertJsonPath('data.3.override.reason', 'Essai commercial')->assertJsonPath('data.3.override.by', $this->owner->name);
        $this->assertTrue($this->company->fresh()->hasFeature(PlatformFeature::Shop));

        // « Mon abonnement » dit à l'entreprise ce qui lui est offert
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.features.3.included', true)->assertJsonPath('data.features.3.source', 'offered')->assertJsonPath('data.features.3.until', $until);

        // Couper remplace l'offre ; revenir à la formule termine l'exception, l'historique reste
        Sanctum::actingAs($this->owner);
        $this->putJson("{$url}/stock", ['state' => 'off', 'reason' => 'Abus'])->assertOk()->assertJsonPath('data.2.on', false)->assertJsonPath('data.2.source', 'cut');
        $this->putJson("{$url}/shop", ['state' => null])->assertOk()->assertJsonPath('data.3.on', false)->assertJsonPath('data.3.override', null);
        $this->assertSame(2, FeatureOverride::query()->count());
        $this->assertSame(1, FeatureOverride::query()->whereNull('ended_at')->count());
        $this->getJson('/api/v1/console/features')->assertJsonPath('data.2.cut', 1)->assertJsonPath('data.2.companies', 0);
    }

    public function test_support_only_offers_for_a_short_time(): void
    {
        Sanctum::actingAs($this->support);
        $url = "/api/v1/console/companies/{$this->company->id}/features";
        $day = fn (int $days) => now($this->company->timezone)->addDays($days)->toDateString();

        $this->putJson("{$url}/shop", ['state' => 'on', 'reason' => 'Essai'])->assertJsonValidationErrors('until');
        $this->putJson("{$url}/shop", ['state' => 'on', 'reason' => 'Essai', 'until' => $day(15)])->assertJsonValidationErrors('until');
        $this->putJson("{$url}/stock", ['state' => 'off', 'reason' => 'Abus', 'until' => $day(3)])->assertJsonValidationErrors('until');
        $this->putJson("{$url}/shop", ['state' => 'on', 'reason' => 'Essai', 'until' => $day(14)])->assertOk()->assertJsonPath('data.3.on', true);

        // Le Comptable lit, sans décider
        Sanctum::actingAs(User::factory()->withRole(Role::PlatformAccountant)->create(['company_id' => null]));
        $this->getJson($url)->assertOk();
        $this->putJson("{$url}/shop", ['state' => 'on', 'reason' => 'Essai', 'until' => $day(2)])->assertForbidden();
    }

    public function test_offers_end_on_their_date_and_the_owner_is_warned_before(): void
    {
        Notification::fake();
        $make = fn (string $feature, int $days) => FeatureOverride::create([
            'company_id' => $this->company->id, 'feature' => $feature, 'state' => 'on', 'reason' => 'Essai',
            'until' => now($this->company->timezone)->addDays($days)->toDateString(),
        ]);
        $past = $make('shop', -1);
        $soon = $make('api', 2);
        $later = $make('call_proof', 20);

        $this->artisan('features:expire')->assertSuccessful();

        $this->assertNotNull($past->fresh()->ended_at);
        $this->assertNull($soon->fresh()->ended_at);
        $this->assertNotNull($soon->fresh()->reminded_at);
        $this->assertNull($later->fresh()->reminded_at);
        Notification::assertSentToTimes($this->owner, FeatureOfferEnding::class, 1);

        // Une seule fois
        $this->artisan('features:expire')->assertSuccessful();
        Notification::assertSentToTimes($this->owner, FeatureOfferEnding::class, 1);
    }

    public function test_products_follow_the_catalogue(): void
    {
        $features = app(Features::class);

        // De base : ouvertes à toutes, quelle que soit la formule ; sur autorisation : fermée
        $company = $this->company->fresh();
        $this->assertTrue($company->hasFeature(PlatformFeature::JibiatAi));
        $this->assertTrue($company->hasFeature(PlatformFeature::Directory));
        $this->assertFalse($company->hasFeature(PlatformFeature::WhatsAppQr));
        $this->assertNotContains('jibiat_ai', $company->features(), 'Les modules de l\'API publique ne changent pas');

        // Annuaire : coupé pour une entreprise, puis éteint pour toutes
        $this->assertSame([], $features->cutCompanyIds(PlatformFeature::Directory));
        $features->decide($company, PlatformFeature::Directory, FeatureOverride::OFF, null, 'Abus', $this->owner);
        $this->assertSame([$company->id], $features->cutCompanyIds(PlatformFeature::Directory));
        $features->switch(PlatformFeature::Directory, false);
        $this->assertNull($features->cutCompanyIds(PlatformFeature::Directory));

        // Jibiat IA : l'écran Jibiat IA et l'onglet Fonctionnalités prennent la même décision
        Sanctum::actingAs($this->owner);
        $this->putJson("/api/v1/console/ai/companies/{$company->id}", ['disabled' => true])->assertOk();
        $this->assertFalse($company->fresh()->hasFeature(PlatformFeature::JibiatAi));
        $this->assertSame('cut', collect($this->getJson("/api/v1/console/companies/{$company->id}/features")->json('data'))->firstWhere('key', 'jibiat_ai')['source']);
        $this->putJson("/api/v1/console/ai/companies/{$company->id}", ['disabled' => false])->assertOk();
        $this->assertTrue($company->fresh()->hasFeature(PlatformFeature::JibiatAi));

        // Reprise de l'ancienne application : le réglage de la plateforme est l'interrupteur général
        $this->putJson('/api/v1/console/settings', ['legacy_enabled' => false])->assertOk()->assertJsonPath('data.legacy_enabled', false);
        $this->assertFalse($features->enabled(PlatformFeature::Legacy));
    }
}

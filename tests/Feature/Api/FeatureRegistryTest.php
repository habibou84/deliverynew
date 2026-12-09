<?php

namespace Tests\Feature\Api;

use App\Enums\PlatformFeature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Services\Platform\DeliveryBilling;
use App\Services\Platform\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Registre des fonctionnalités, étape 1 : interrupteur général, exception par entreprise, puis la formule. Sans
 * interrupteur ni exception, chaque entreprise garde exactement ses droits d'avant.
 */
class FeatureRegistryTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
    }

    private function onPlan(array $features): void
    {
        $plan = Plan::create(['name' => 'Essentiel', 'price_monthly' => 25000, 'features' => $features]);
        $this->company->update(['plan_id' => $plan->id]);
    }

    private function override(PlatformFeature $feature, string $state, ?string $until = null): FeatureOverride
    {
        return FeatureOverride::create([
            'company_id' => $this->company->id, 'feature' => $feature->value, 'state' => $state, 'until' => $until, 'reason' => 'Essai',
        ]);
    }

    public function test_rights_are_unchanged_without_switch_or_override(): void
    {
        // Sans formule : tout, sauf ce qui demande une autorisation de Jibiat
        foreach (PlatformFeature::cases() as $feature) {
            // (l'espace e-commerçant est accordé d'office dans les tests : FEATURES_GRANTED de phpunit.xml)
            $granted = in_array($feature->value, config('platform.features_granted'), true);
            $this->assertSame($feature->tier() !== PlatformFeature::GRANT || $granted, $this->company->hasFeature($feature));
        }
        $this->assertSame(Features::BY_NO_PLAN, app(Features::class)->state($this->company, PlatformFeature::Stock)['source']);

        // Avec une formule : ses modules seulement
        $this->onPlan(['stock', 'api']);
        $this->assertSame(['api', 'stock'], $this->company->fresh()->features());
        $this->assertSame(Features::BY_PLAN, app(Features::class)->state($this->company->fresh(), PlatformFeature::Shop)['source']);

        // À la course livrée : rien sans le Pro
        $company = $this->company->fresh();
        $company->forceFill(['billing_mode' => DeliveryBilling::DELIVERY])->save();
        $this->assertSame(app(DeliveryBilling::class)->proActive($company), $company->hasFeature(PlatformFeature::Stock));
        $this->assertSame(Features::BY_PRO, app(Features::class)->state($company, PlatformFeature::Stock)['source']);
    }

    public function test_an_override_offers_or_cuts_a_feature_for_one_company(): void
    {
        $this->onPlan(['stock']);
        $company = $this->company->fresh();

        $offer = $this->override(PlatformFeature::Shop, FeatureOverride::ON, now($company->timezone)->addDays(3)->toDateString());
        $this->override(PlatformFeature::Stock, FeatureOverride::OFF);
        $this->assertTrue($company->hasFeature(PlatformFeature::Shop));
        $this->assertFalse($company->hasFeature(PlatformFeature::Stock));
        $state = app(Features::class)->state($company, PlatformFeature::Shop);
        $this->assertSame([Features::BY_OFFER, 'Essai'], [$state['source'], $state['reason']]);
        $this->assertSame(Features::BY_CUT, app(Features::class)->state($company, PlatformFeature::Stock)['source']);

        // Le dernier jour est compris ; le lendemain, retour à la formule
        $offer->update(['until' => now($company->timezone)->toDateString()]);
        $this->assertTrue($company->hasFeature(PlatformFeature::Shop));
        $offer->update(['until' => now($company->timezone)->subDay()->toDateString()]);
        $this->assertFalse($company->hasFeature(PlatformFeature::Shop));

        // Exception terminée : la formule reprend la main
        FeatureOverride::query()->where('feature', 'stock')->update(['ended_at' => now()]);
        app(Features::class)->forget();
        $this->assertTrue($company->hasFeature(PlatformFeature::Stock));
    }

    public function test_an_override_also_applies_to_per_delivery_companies(): void
    {
        $this->company->forceFill(['billing_mode' => DeliveryBilling::DELIVERY])->save();
        $this->assertFalse($this->company->hasFeature(PlatformFeature::CallProof));

        $this->override(PlatformFeature::CallProof, FeatureOverride::ON);
        $this->assertTrue($this->company->hasFeature(PlatformFeature::CallProof));
    }

    public function test_the_platform_switch_beats_everything(): void
    {
        $this->override(PlatformFeature::Shop, FeatureOverride::ON);
        app(Features::class)->switch(PlatformFeature::Shop, false);

        $this->assertFalse($this->company->hasFeature(PlatformFeature::Shop));
        $this->assertSame(Features::BY_SWITCH, app(Features::class)->state($this->company, PlatformFeature::Shop)['source']);
        $this->assertTrue($this->company->hasFeature(PlatformFeature::Stock));

        app(Features::class)->switch(PlatformFeature::Shop, true);
        $this->assertTrue($this->company->hasFeature(PlatformFeature::Shop));
    }
}

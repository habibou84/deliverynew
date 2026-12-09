<?php

namespace Tests\Feature\Api;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\Platform\BrandedApps;
use App\Services\Platform\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/** Espace e-commerçant de l'entreprise : coupé par défaut (Jibiat Marchand), ouvert entreprise par entreprise */
class MerchantSpaceTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        // En production, rien n'est accordé d'office
        config(['platform.features_granted' => []]);
        app(Features::class)->forget();
    }

    public function test_the_space_is_closed_by_default_and_the_account_only_links_jibiat_marchand(): void
    {
        $this->assertFalse($this->company->hasFeature(PlatformFeature::MerchantSpace));
        $this->assertSame('grant', app(Features::class)->state($this->company, PlatformFeature::MerchantSpace)['source']);

        Sanctum::actingAs($this->merchantUser);
        $this->getJson('/api/v1/orders')->assertForbidden()
            ->assertJsonPath('code', 'merchant_space_off')
            ->assertJsonPath('jibiat_marchand_url', $this->company->jibiatMarchandInviteUrl());
        $this->postJson('/api/v1/quotes', [])->assertForbidden();
        // Le compte reste lisible : la page de renvoi et l'autorisation de Jibiat Marchand en ont besoin
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.company.merchant_space', false)
            ->assertJsonPath('data.company.jibiat_marchand_url', $this->company->jibiatMarchandInviteUrl());

        // L'équipe de l'entreprise n'est pas concernée
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/orders')->assertOk();
    }

    public function test_jibiat_marchand_keeps_working_through_the_public_api(): void
    {
        [, $key] = ApiKey::issue($this->merchant, 'Jibiat Marchand', ['orders:read'], $this->merchantUser, client: 'jibiat-marchand');

        $this->withToken($key)->getJson('/api/public/v1/me')->assertOk();
        $this->withToken($key)->getJson('/api/public/v1/orders')->assertOk();
    }

    public function test_the_owner_opens_the_space_for_one_company(): void
    {
        $owner = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/console/companies/{$this->company->id}/features/merchant_space", ['state' => FeatureOverride::ON, 'reason' => 'Marque propre'])->assertOk();

        $this->assertTrue($this->company->fresh()->hasFeature(PlatformFeature::MerchantSpace));
        Sanctum::actingAs($this->merchantUser->fresh());
        $this->getJson('/api/v1/orders')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.company.merchant_space', true);
    }

    public function test_the_public_page_and_the_android_build_follow_the_switch(): void
    {
        $this->assertNotContains('ecommercant', app(BrandedApps::class)->buildable($this->company));

        FeatureOverride::create(['company_id' => $this->company->id, 'feature' => 'merchant_space', 'state' => FeatureOverride::ON, 'reason' => 'Marque propre']);
        app(Features::class)->forget();
        $this->assertContains('ecommercant', app(BrandedApps::class)->buildable($this->company->fresh()));
    }
}

<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\User;
use App\Services\Platform\Billing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * « Illimité » et « sans formule » sont deux choses : en illimité rien ne limite ; sans formule, l'entreprise
 * choisit elle-même la sienne dans « Mon abonnement », et ne crée plus de courses d'ici là.
 */
class PlanChoiceTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private User $root;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06 10:00:00');
        Carbon::setTestNow('2026-12-06 10:00:00');
        $this->buildWorld();
        $this->root = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        $this->plan = Plan::create(['name' => 'Essentiel', 'price_monthly' => 31000, 'included_orders' => 100, 'overage_per_order' => 100, 'is_active' => true, 'position' => 1, 'features' => []]);
        $this->company->forceFill(['created_at' => '2026-01-10 08:00:00'])->save();
    }

    public function test_unlimited_stays_free_and_without_plan_the_company_chooses_and_pays_thirty_days(): void
    {
        // Illimité (comme avant) : rien ne limite, rien à choisir
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.must_choose_plan', false)->assertJsonPath('data.plan_offers', null)->assertJsonPath('data.billing.state', 'ok');
        $this->assertFalse(app(Billing::class)->isRestricted($this->company->fresh()));
        $this->postJson('/api/v1/subscription/plan', ['plan_id' => $this->plan->id])->assertJsonValidationErrors('plan_id');

        // La console retire la formule pour que l'entreprise choisisse : plus de nouvelles courses d'ici là
        Sanctum::actingAs($this->root);
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['plan_id' => null, 'must_choose_plan' => true])->assertOk()->assertJsonPath('data.must_choose_plan', true);
        $this->assertTrue(app(Billing::class)->isRestricted($this->company->fresh()));

        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.must_choose_plan', true)->assertJsonPath('data.billing.state', 'choose')
            ->assertJsonPath('data.plan_offers.0.name', 'Essentiel');
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.company.billing_state', 'choose');

        // Elle choisit : formule dès aujourd'hui, 30 jours (jusqu'au 4 janvier) à payer tout de suite, sans prorata
        $invoice = $this->postJson('/api/v1/subscription/plan', ['plan_id' => $this->plan->id])->assertCreated()->json('data.invoice');
        $this->assertSame(['open', 31000, '2026-12-06', '2027-01-04'], [$invoice['status'], $invoice['total'], $invoice['period_start'], $invoice['period_end']]);
        $company = $this->company->fresh();
        $this->assertSame([$this->plan->id, false, '2026-12-06'], [$company->plan_id, $company->must_choose_plan, $company->plan_started_at->toDateString()]);
        $this->assertFalse(app(Billing::class)->isRestricted($company));
        $this->getJson('/api/v1/subscription')->assertJsonPath('data.plan.name', 'Essentiel')->assertJsonPath('data.plan_offers', null);
        // Une fois choisie, elle ne se change plus seule
        $this->postJson('/api/v1/subscription/plan', ['plan_id' => $this->plan->id])->assertJsonValidationErrors('plan_id');
        $this->assertSame(1, PlatformInvoice::count());
    }

    public function test_the_console_sets_unlimited_or_a_plan_and_only_the_console(): void
    {
        $this->company->update(['must_choose_plan' => true]);

        // L'entreprise ne se met pas en illimité elle-même
        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['must_choose_plan' => false])->assertForbidden();

        Sanctum::actingAs($this->root);
        // Illimité
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['plan_id' => null, 'must_choose_plan' => false])->assertOk()->assertJsonPath('data.must_choose_plan', false);
        $this->assertFalse(app(Billing::class)->isRestricted($this->company->fresh()));
        // Une formule attribuée par la console : plus rien à choisir, même si la case est envoyée
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['plan_id' => $this->plan->id, 'must_choose_plan' => true])->assertOk()->assertJsonPath('data.must_choose_plan', false);
        $this->assertFalse($this->company->fresh()->must_choose_plan);
        $this->getJson('/api/v1/console/companies')->assertOk()->assertJsonPath('data.0.must_choose_plan', false);
    }

    public function test_a_plan_given_by_the_console_is_billed_thirty_days_from_that_day(): void
    {
        // Entreprise en illimité depuis janvier ; la console lui attribue une formule le 6 décembre
        Sanctum::actingAs($this->root);
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['plan_id' => $this->plan->id])->assertOk();
        $this->assertSame('2026-12-06', $this->company->fresh()->plan_started_at->toDateString());

        // Facture d'avance la nuit suivante : du 6 décembre au 4 janvier, forfait entier
        $this->artisan('billing:invoice')->assertSuccessful();
        $invoice = PlatformInvoice::query()->sole();
        $this->assertSame(['2026-12-06', '2027-01-04', 31000, true], [$invoice->period_start->toDateString(), $invoice->period_end->toDateString(), $invoice->base_amount, $invoice->prepaid]);

        // Changer de formule ne déplace pas le départ ; la retirer l'efface
        $other = Plan::create(['name' => 'Pro', 'price_monthly' => 62000, 'included_orders' => 500, 'overage_per_order' => 100, 'is_active' => true, 'position' => 2, 'features' => []]);
        CarbonImmutable::setTestNow('2026-12-20 10:00:00');
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['plan_id' => $other->id])->assertOk();
        $this->assertSame('2026-12-06', $this->company->fresh()->plan_started_at->toDateString());
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['plan_id' => null])->assertOk();
        $this->assertNull($this->company->fresh()->plan_started_at);
    }
}

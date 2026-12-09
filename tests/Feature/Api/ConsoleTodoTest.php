<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\AppOption;
use App\Models\FeatureOverride;
use App\Models\PlaceReport;
use App\Models\PlatformInvoice;
use App\Models\PlatformWavePayment;
use App\Models\SupportSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Console, étape 3 : file « À traiter » selon le rôle, et historique des sessions d'assistance.
 */
class ConsoleTodoTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->owner = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
    }

    public function test_the_queue_gathers_what_awaits_an_action_most_urgent_first(): void
    {
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/console/todo')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.badge', 0);

        $invoice = PlatformInvoice::create([
            'company_id' => $this->company->id, 'number' => 'FAC-2026-0001', 'period' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'plan_name' => 'Essentiel', 'base_amount' => 25000, 'included_orders' => 100, 'orders_count' => 10, 'overage_orders' => 0, 'overage_per_order' => 0,
            'overage_amount' => 0, 'total' => 25000, 'amount_paid' => 5000, 'status' => PlatformInvoice::OPEN,
            'issued_at' => now()->subDays(20), 'due_at' => now()->subDays(5),
        ]);
        PlatformWavePayment::create(['platform_invoice_id' => $invoice->id, 'company_id' => $this->company->id, 'amount' => 20000, 'payer_phone' => '+2250700000001', 'status' => PlatformWavePayment::PENDING]);
        AppOption::create(['company_id' => $this->company->id, 'platform' => 'android', 'status' => AppOption::PENDING, 'price' => 10000]);
        FeatureOverride::create(['company_id' => $this->company->id, 'feature' => 'shop', 'state' => 'on', 'reason' => 'Essai', 'until' => now()->addDays(2)->toDateString()]);
        FeatureOverride::create(['company_id' => $this->company->id, 'feature' => 'api', 'state' => 'on', 'reason' => 'Essai', 'until' => now()->addDays(40)->toDateString()]);
        PlaceReport::create(['company_id' => $this->company->id, 'name' => 'Faya', 'parent_code' => 'CI-AB-COC', 'status' => 'pending']);
        $this->company->update(['trial_ends_at' => now()->addDays(3)]);

        $this->getJson('/api/v1/console/todo')->assertOk()
            ->assertJsonPath('data.0.key', 'wave_payments')->assertJsonPath('data.0.level', 'urgent')
            ->assertJsonPath('data.1.key', 'late_invoices')->assertJsonPath('data.1.count', 1)
            ->assertJsonPath('data.2.key', 'app_options')
            ->assertJsonPath('data.3.key', 'feature_offers')->assertJsonPath('data.3.count', 1)
            ->assertJsonPath('data.3.href', "/console/entreprises/{$this->company->id}?onglet=fonctionnalites")
            ->assertJsonPath('data.4.key', 'trials')
            ->assertJsonPath('data.5.key', 'place_reports')
            ->assertJsonPath('meta.urgent', 2)->assertJsonPath('meta.week', 3)->assertJsonPath('meta.info', 1)->assertJsonPath('meta.badge', 5);

        // Le Support ne voit pas l'argent, le Comptable ne voit pas les lieux
        Sanctum::actingAs(User::factory()->withRole(Role::PlatformSupport)->create(['company_id' => null]));
        $this->assertSame(['app_options', 'feature_offers', 'trials', 'place_reports'], $this->getJson('/api/v1/console/todo')->assertOk()->json('data.*.key'));
        Sanctum::actingAs(User::factory()->withRole(Role::PlatformAccountant)->create(['company_id' => null]));
        $this->assertSame(['wave_payments', 'late_invoices', 'app_options', 'trials'], $this->getJson('/api/v1/console/todo')->assertOk()->json('data.*.key'));

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/console/todo')->assertForbidden();
    }

    public function test_support_reads_the_history_of_support_sessions(): void
    {
        SupportSession::create(['company_id' => $this->company->id, 'opened_by' => $this->owner->id, 'user_id' => $this->admin->id, 'reason' => 'Réglage des tarifs', 'expires_at' => now()->addHour()]);

        Sanctum::actingAs(User::factory()->withRole(Role::PlatformSupport)->create(['company_id' => null]));
        $this->getJson('/api/v1/console/support-sessions')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company.name', $this->company->name)->assertJsonPath('data.0.reason', 'Réglage des tarifs')->assertJsonPath('data.0.open', true);

        Sanctum::actingAs(User::factory()->withRole(Role::PlatformAccountant)->create(['company_id' => null]));
        $this->getJson('/api/v1/console/support-sessions')->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Api;

use App\Enums\AssignmentType;
use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\Courier;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\User;
use App\Notifications\PlatformBillingNotice;
use App\Services\Orders\OrderDispatcher;
use App\Services\Platform\Billing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Formule par défaut : cochée dans la console (une seule), attribuée aux nouvelles entreprises. Gratuite (0 F), ses
 * courses incluses limitent la période et ses livreurs sont limités. L'entreprise passe seule à une formule payante,
 * active au paiement validé ; une formule payante impayée après le délai de grâce ramène à la formule par défaut (au
 * lieu de bloquer les courses), avec les livreurs ramenés à sa limite et réactivés au retour d'une formule payante.
 */
class DefaultPlanTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private User $root;

    private Plan $free;

    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00', 'Africa/Abidjan'));
        $this->buildWorld();
        $this->root = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null, 'phone' => '+2250700000099']);
        $this->free = Plan::create(['name' => 'Gratuit', 'price_monthly' => 0, 'included_orders' => 2, 'max_couriers' => 2, 'features' => [], 'is_active' => true, 'position' => 0]);
        $this->pro = Plan::create(['name' => 'Pro', 'price_monthly' => 31000, 'max_couriers' => 5, 'features' => [], 'is_active' => true, 'position' => 1]);
        $this->company->forceFill(['created_at' => '2026-01-01 00:00:00'])->save();
    }

    private function pay(PlatformInvoice $invoice): void
    {
        app(Billing::class)->recordPayment($invoice->fresh(), ['amount' => $invoice->fresh()->balance(), 'method' => 'mobile_money', 'paid_on' => now()->toDateString()], $this->root);
    }

    private function makeDefault(Plan $plan): void
    {
        Sanctum::actingAs($this->root);
        $this->patchJson("/api/v1/console/plans/{$plan->id}", ['is_default' => true])->assertOk()->assertJsonPath('data.is_default', true);
    }

    private function courier(string $name): Courier
    {
        return $this->userWithRole(Role::Courier, ['name' => $name])->courier;
    }

    public function test_the_console_sets_one_default_plan_given_to_new_companies(): void
    {
        $this->makeDefault($this->pro);
        $this->makeDefault($this->free);
        $this->assertSame([false, true], [$this->pro->fresh()->is_default, $this->free->fresh()->is_default]);
        $this->getJson('/api/v1/console/plans')->assertOk();
        // Une formule par défaut reste proposée
        $this->patchJson("/api/v1/console/plans/{$this->free->id}", ['is_default' => true, 'is_active' => false])->assertJsonValidationErrors('is_default');

        // Inscription sans formule choisie : la formule par défaut, sans essai (elle est gratuite)
        config(['platform.domain' => 'jibiat.test', 'platform.trial_days' => 30]);
        $this->getJson('http://admin.jibiat.test/api/v1/company-signup')->assertOk()->assertJsonPath('data.default_plan_id', $this->free->id);
        $this->postJson('http://admin.jibiat.test/api/v1/company-signup', [
            'name' => 'Rapide Express', 'slug' => 'rapide-express', 'admin_name' => 'Awa', 'phone' => '07 01 02 03 04',
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'accept_terms' => true,
        ])->assertCreated();
        $company = Company::query()->where('slug', 'rapide-express')->sole();
        $this->assertSame([$this->free->id, null], [$company->plan_id, $company->trial_ends_at]);
    }

    public function test_the_free_plan_limits_orders_of_the_month_and_couriers(): void
    {
        $this->company->forceFill(['plan_id' => $this->free->id])->save();
        $this->createOrder([], $this->admin);
        $cancelled = $this->createOrder([], $this->admin);
        $cancelled->forceFill(['status' => OrderStatus::Cancelled])->save();
        $this->createOrder([], $this->admin);

        Sanctum::actingAs($this->admin);
        $this->assertSame(['included' => 2, 'packs' => 0, 'used' => 2, 'left' => 0], $this->getJson('/api/v1/subscription')->json('data.prepaid.quota'));
        try {
            $this->createOrder([], $this->admin);
            $this->fail('Course acceptée au-delà de la formule gratuite.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('formule payante', $e->getMessage());
        }
        // L'e-commerçant (et l'API publique) : le message neutre
        try {
            $this->createOrder([], $this->merchantUser);
            $this->fail('Course acceptée au-delà de la formule gratuite.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('Contactez votre entreprise de livraison', $e->getMessage());
        }

        // Le mois suivant, tout repart
        $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00', 'Africa/Abidjan'));
        $this->createOrder([], $this->admin);

        // Deux livreurs actifs (A et B) : pas un de plus
        $this->postJson('/api/v1/users', ['name' => 'Moussa', 'phone' => '+2250705060708', 'role' => 'courier', 'password' => 'secret-123'])
            ->assertJsonValidationErrors('role');
    }

    public function test_the_company_takes_a_paid_plan_active_once_paid_and_billed_once(): void
    {
        $this->company->forceFill(['plan_id' => $this->free->id])->save();
        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/subscription')->assertOk()->json('data');
        // Pas de prorata : 30 jours de 31 000 F
        $this->assertSame(['Pro', 31000, '2026-12-06', '2027-01-04'], [$data['upgrade_offers'][0]['name'], $data['upgrade_offers'][0]['amount'], $data['upgrade_offers'][0]['from'], $data['upgrade_offers'][0]['to']]);
        $this->assertTrue($data['plan']['is_free']);

        $invoice = $this->postJson('/api/v1/subscription/upgrade', ['plan_id' => $this->pro->id])->assertCreated()
            ->assertJsonPath('data.invoice.total', 31000)->assertJsonPath('data.invoice.kind', 'plan')->json('data.invoice');
        // Pas encore payée : toujours la formule gratuite, rien de bloqué
        $this->assertSame($this->free->id, $this->company->fresh()->plan_id);
        $this->assertFalse(app(Billing::class)->isRestricted($this->company->fresh()));
        $this->getJson('/api/v1/subscription')->assertJsonPath('data.pending_plan.id', $invoice['id']);
        // La formule gratuite ne se prend pas comme « formule payante »
        $this->postJson('/api/v1/subscription/upgrade', ['plan_id' => $this->free->id])->assertJsonValidationErrors('plan_id');

        // Payée le 8 : ses 30 jours commencent le 8 (du 08/12 au 06/01)
        $this->travelTo(CarbonImmutable::parse('2026-12-08 11:00', 'Africa/Abidjan'));
        $this->pay(PlatformInvoice::find($invoice['id']));
        $company = $this->company->fresh();
        $this->assertSame([$this->pro->id, '2026-12-08'], [$company->plan_id, $company->plan_started_at->toDateString()]);
        $paid = PlatformInvoice::find($invoice['id']);
        $this->assertSame(['2026-12-08', '2027-01-06'], [$paid->period_start->toDateString(), $paid->period_end->toDateString()]);
        $this->assertNull(app(Billing::class)->orderQuota($company));
        // Plus de formule payante à prendre seule
        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/v1/subscription')->assertJsonPath('data.upgrade_offers', null)
            ->assertJsonPath('data.billing_period.period_start', '2026-12-08')->assertJsonPath('data.billing_period.period_end', '2027-01-06');

        // Rien de refacturé d'ici là ; la période du 7 janvier d'avance, en entier
        $this->travelTo(CarbonImmutable::parse('2026-12-27 01:30', 'Africa/Abidjan'));
        $this->artisan('billing:invoice')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 01:30', 'Africa/Abidjan'));
        $this->artisan('billing:invoice')->assertSuccessful();
        $next = PlatformInvoice::query()->subscriptions()->sole();
        $this->assertSame(['2027-01-07', '2027-01-07', 31000], [$next->period, $next->due_at->toDateString(), $next->total]);
    }

    public function test_an_unpaid_plan_goes_back_to_the_default_plan_with_its_couriers(): void
    {
        $this->makeDefault($this->free);
        $this->company->forceFill(['plan_id' => $this->pro->id, 'plan_started_at' => '2026-12-06'])->save();
        // Période du 6 décembre au 4 janvier payée
        $this->pay(app(Billing::class)->invoiceFor($this->company->fresh(), '2026-12-06', true));
        // Cinq livreurs : A, B (déjà là), C, D, E ; B a des colis en main
        $c = $this->courier('Chantal');
        $d = $this->courier('Didier');
        $e = $this->courier('Emma');
        $held = $this->createOrder([], $this->admin);
        $held->forceFill(['status' => OrderStatus::PickedUp, 'picked_up_at' => now(), 'held_by_courier_id' => $this->courierB->id])->save();

        // Période suivante (du 5 janvier) facturée d'avance, pas payée
        $this->travelTo(CarbonImmutable::parse('2026-12-31 01:30', 'Africa/Abidjan'));
        $this->artisan('billing:invoice')->assertSuccessful();
        $january = PlatformInvoice::query()->subscriptions()->where('period', '2027-01-05')->sole();

        // L'entreprise choisit de garder Didier ; l'écran montre qui resterait
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/v1/subscription/kept-couriers', ['courier_ids' => [$d->id, $c->id, $e->id]])->assertJsonValidationErrors('courier_ids');
        $fallback = $this->putJson('/api/v1/subscription/kept-couriers', ['courier_ids' => [$d->id]])->assertOk()->json('data');
        $this->assertSame([2, 5], [$fallback['couriers']['limit'], $fallback['couriers']['active']]);
        $kept = collect($fallback['couriers']['list'])->where('kept', true)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$d->id, $this->courierB->id], $kept);

        // Rappel : il dit la formule qui prendra le relais, pas un blocage
        $this->travelTo(CarbonImmutable::parse('2027-01-06 09:00', 'Africa/Abidjan'));
        $this->artisan('billing:remind')->assertSuccessful();
        Notification::assertSentTo($this->admin, fn (PlatformBillingNotice $n) => str_contains($n->toArray($this->admin)['body'], 'formule « Gratuit » le 08/01/2027'));

        // Le 8 à minuit : jamais bloquée, repassée à la formule gratuite
        $this->travelTo(CarbonImmutable::parse('2027-01-07 23:00', 'Africa/Abidjan'));
        $this->artisan('billing:downgrade')->assertSuccessful();
        $this->assertSame($this->pro->id, $this->company->fresh()->plan_id);
        $this->travelTo(CarbonImmutable::parse('2027-01-08 00:10', 'Africa/Abidjan'));
        $this->assertFalse(app(Billing::class)->isRestricted($this->company->fresh()));
        $this->artisan('billing:downgrade')->assertSuccessful();

        $company = $this->company->fresh();
        $this->assertSame($this->free->id, $company->plan_id);
        $this->assertSame(PlatformInvoice::VOID, $january->fresh()->status);
        $status = fn (Courier $courier) => $courier->fresh()->user->status;
        // Gardés : Didier (choisi) et Awa (colis en main) ; les autres suspendus, aucun en pleine course
        $this->assertSame([UserStatus::Active, UserStatus::Active], [$status($d), $status($this->courierB)]);
        $this->assertSame([UserStatus::Suspended, UserStatus::Suspended, UserStatus::Suspended], [$status($this->courierA), $status($c), $status($e)]);
        Notification::assertSentTo($this->admin, fn (PlatformBillingNotice $n) => $n->stage === 'downgraded');

        // Retour à une formule payante : livreurs réactivés
        Sanctum::actingAs($this->admin->fresh());
        $upgrade = $this->postJson('/api/v1/subscription/upgrade', ['plan_id' => $this->pro->id])->assertCreated()->json('data.invoice');
        $this->pay(PlatformInvoice::find($upgrade['id']));
        $this->assertSame($this->pro->id, $this->company->fresh()->plan_id);
        // Revenue d'une formule gratuite : sa période commence le jour du paiement
        $this->assertSame(['2027-01-08', '2027-02-06'], [Billing::currentPeriod($this->company->fresh())['start']->toDateString(), Billing::currentPeriod($this->company->fresh())['end']->toDateString()]);
        $this->assertSame([UserStatus::Active, UserStatus::Active, UserStatus::Active], [$status($this->courierA), $status($c), $status($e)]);
        $this->assertSame(0, Courier::query()->whereNotNull('plan_suspended_at')->count());
    }

    public function test_modules_of_paid_plans_stay_marked_pro(): void
    {
        $this->makeDefault($this->free);
        $this->pro->update(['features' => ['stock', 'api']]);
        $this->free->update(['features' => ['api']]);
        $this->company->forceFill(['plan_id' => $this->free->id])->save();

        // Formule gratuite : le stock (seulement dans la formule Pro) est marqué « PRO », avec la formule qui l'a ;
        // l'API, déjà dans la formule gratuite, non
        Sanctum::actingAs($this->admin);
        $pro = $this->getJson('/api/v1/auth/me')->assertOk()->json('data.company.plan_pro');
        $this->assertContains('stock', $pro['features']);
        $this->assertNotContains('api', $pro['features']);
        $this->assertSame('Pro', $pro['plans']['stock']);
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::Stock));
        // La carte de la formule Pro montre ses avantages
        $offer = $this->getJson('/api/v1/subscription')->json('data.upgrade_offers.0');
        $this->assertEqualsCanonicalizing(['api', 'stock'], array_column($offer['features'], 'key'));

        // Formule Pro payée : toujours marqué « PRO », compris dans la formule
        $invoice = $this->postJson('/api/v1/subscription/upgrade', ['plan_id' => $this->pro->id])->assertCreated()->json('data.invoice');
        $this->pay(PlatformInvoice::find($invoice['id']));
        Sanctum::actingAs($this->admin->fresh());
        $pro = $this->getJson('/api/v1/auth/me')->json('data.company.plan_pro');
        $this->assertContains('stock', $pro['features']);
        $this->assertArrayNotHasKey('stock', $pro['plans']);
        $this->assertTrue($this->company->fresh()->hasFeature(PlatformFeature::Stock));

        // À la course livrée : le Pro de ce mode (company.pro), pas celui des formules
        $this->company->forceFill(['billing_mode' => 'delivery'])->save();
        Sanctum::actingAs($this->admin->fresh());
        $this->assertNull($this->getJson('/api/v1/auth/me')->json('data.company.plan_pro'));
    }

    public function test_a_busy_courier_finishes_then_is_suspended(): void
    {
        $this->makeDefault($this->free);
        $this->free->update(['max_couriers' => 1]);
        $this->company->forceFill(['plan_id' => $this->pro->id])->save();
        // Awa a le plus livré : gardée ; Koffi a de l'argent... ici des colis en main : il termine
        $delivered = $this->createOrder([], $this->admin);
        $delivered->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now(), 'delivery_courier_id' => $this->courierB->id])->save();
        $held = $this->createOrder([], $this->admin);
        $held->forceFill(['status' => OrderStatus::PickedUp, 'picked_up_at' => now(), 'held_by_courier_id' => $this->courierA->id])->save();
        // Awa aussi a un colis : les deux sont occupés, Awa passe devant (plus de livraisons)
        $other = $this->createOrder([], $this->admin);
        $other->forceFill(['status' => OrderStatus::PickedUp, 'picked_up_at' => now(), 'held_by_courier_id' => $this->courierB->id])->save();

        $this->travelTo(CarbonImmutable::parse('2026-12-27 01:30', 'Africa/Abidjan'));
        $this->artisan('billing:invoice')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 00:10', 'Africa/Abidjan'));
        $this->artisan('billing:downgrade')->assertSuccessful();

        $koffi = $this->courierA->fresh();
        $this->assertSame(UserStatus::Active, $koffi->user->status);
        $this->assertNotNull($koffi->plan_suspension_due_at);
        // Plus de nouvelle course pour lui
        $next = $this->createOrder([], $this->admin);
        try {
            app(OrderDispatcher::class)->assign($this->admin, $next, AssignmentType::Pickup, $koffi);
            $this->fail('Course confiée à un livreur en attente de suspension.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('termine ses courses', $e->getMessage());
        }
        // Encore occupé à l'heure suivante ; libre ensuite : suspendu
        $this->artisan('billing:downgrade --pending')->assertSuccessful();
        $this->assertSame(UserStatus::Active, $koffi->fresh()->user->status);
        $held->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now(), 'held_by_courier_id' => null])->save();
        $this->artisan('billing:downgrade --pending')->assertSuccessful();
        $koffi = $koffi->fresh();
        $this->assertSame([UserStatus::Suspended, null], [$koffi->user->status, $koffi->plan_suspension_due_at]);
        $this->assertNotNull($koffi->plan_suspended_at);
        $this->assertSame(UserStatus::Active, $this->courierB->fresh()->user->status);
    }

    public function test_without_a_default_plan_nothing_changes(): void
    {
        $this->company->forceFill(['plan_id' => $this->pro->id])->save();
        $this->travelTo(CarbonImmutable::parse('2026-12-27 01:30', 'Africa/Abidjan'));
        $this->artisan('billing:invoice')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'Africa/Abidjan'));
        $this->artisan('billing:downgrade')->assertSuccessful();
        $this->assertSame($this->pro->id, $this->company->fresh()->plan_id);
        $this->assertTrue(app(Billing::class)->isRestricted($this->company->fresh()));
    }
}

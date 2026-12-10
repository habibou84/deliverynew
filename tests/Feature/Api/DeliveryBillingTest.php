<?php

namespace Tests\Feature\Api;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\User;
use App\Notifications\ProBalanceNotice;
use App\Services\Ai\JibiatAi;
use App\Services\Platform\Billing;
use App\Services\Platform\DeliveryBilling;
use App\Services\Platform\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Facturation à la course livrée, au choix avec l'abonnement : travail manuel gratuit et sans limite ; Pro payé
 * d'avance en packs de courses, une course retirée du solde à chaque livraison réussie ; solde épuisé : le Pro tient
 * jusqu'au soir puis s'arrête, sans jamais bloquer les courses ; bascule entre les deux modes dans la console.
 */
class DeliveryBillingTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private Plan $plan;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'Africa/Abidjan'));
        $this->buildWorld();
        $this->plan = Plan::create([
            'name' => 'Essentiel', 'price_monthly' => 25000, 'included_orders' => 1, 'overage_per_order' => 30,
            'max_couriers' => 2, 'features' => [], 'ai_points' => 100,
        ]);
        $this->company->forceFill(['plan_id' => $this->plan->id, 'created_at' => '2026-01-01 00:00:00'])->save();
        $this->root = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null, 'phone' => '+2250700000099']);
    }

    private function toDelivery(): Company
    {
        return $this->company = app(DeliveryBilling::class)->switch($this->company, DeliveryBilling::DELIVERY);
    }

    private function deliver(?Order $order = null): Order
    {
        $order ??= $this->createOrder();
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'pickup', 'courier_id' => $this->courierA->id]);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'delivery', 'courier_id' => $this->courierB->id]);
        Sanctum::actingAs($this->courierA->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'picked_up'])->assertOk();
        Sanctum::actingAs($this->courierB->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'out_for_delivery'])->assertOk();
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivered'])->assertOk();

        return $order->fresh();
    }

    private function pay(PlatformInvoice $invoice): void
    {
        app(Billing::class)->recordPayment($invoice->fresh(), ['amount' => $invoice->fresh()->balance(), 'method' => 'mobile_money', 'paid_on' => now()->toDateString()], $this->root);
    }

    public function test_switching_to_per_delivery_offers_the_welcome_deliveries_once_and_lifts_every_limit(): void
    {
        $company = $this->toDelivery();

        $this->assertTrue($company->isPerDelivery());
        $this->assertSame([100, 100, '2026-11-20'], [$company->pro_credits, $company->ai_credits, $company->billing_mode_since->toDateString()]);
        // Tous les modules avec le Pro, sans regarder la formule (qui n'en comprend aucun)
        $this->assertTrue($company->hasFeature(PlatformFeature::Stock));

        // Plus de quota de courses, plus de limite de livreurs, plus de facture de période
        $this->createOrder();
        $this->createOrder();
        $this->userWithRole(Role::Courier);
        app(Subscription::class)->ensureCourierRoom($company->fresh());
        $this->travelTo(CarbonImmutable::parse('2026-11-27 01:30', 'Africa/Abidjan'));
        $this->artisan('billing:invoice')->assertSuccessful();
        $this->assertSame(0, PlatformInvoice::count());

        // Aller-retour : les courses de bienvenue ne sont offertes qu'une fois
        app(DeliveryBilling::class)->switch($company, DeliveryBilling::SUBSCRIPTION);
        $company = app(DeliveryBilling::class)->switch($company->fresh(), DeliveryBilling::DELIVERY);
        $this->assertSame(100, $company->pro_credits);
    }

    public function test_one_delivery_is_taken_from_the_balance_only_when_the_order_is_delivered(): void
    {
        $this->toDelivery();
        $cancelled = $this->createOrder();
        Sanctum::actingAs($this->merchantUser);
        $this->postJson("/api/v1/orders/{$cancelled->id}/status", ['status' => 'cancelled', 'cancel_reason_code' => 'customer_cancelled'])->assertOk();
        $this->assertSame(100, $this->company->fresh()->pro_credits);

        $order = $this->deliver();

        $this->assertSame(99, $this->company->fresh()->pro_credits);
        $this->assertNotNull($order->pro_billed_at);
    }

    public function test_nothing_is_counted_when_pro_is_switched_off_and_modules_stop(): void
    {
        $this->toDelivery();
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/v1/subscription/pro', ['enabled' => false])->assertOk()
            ->assertJsonPath('data.billing_mode', 'delivery')
            ->assertJsonPath('data.pro.enabled', false)
            ->assertJsonPath('data.pro.active', false)
            ->assertJsonPath('data.pro.credits', 100);

        $order = $this->deliver();

        $this->assertSame(100, $this->company->fresh()->pro_credits);
        $this->assertNull($order->pro_billed_at);
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::Stock));
    }

    public function test_an_empty_balance_keeps_pro_until_the_evening_and_never_blocks_orders(): void
    {
        $this->toDelivery();
        $this->company->forceFill(['pro_credits' => 1])->save();

        $this->deliver();
        $company = $this->company->fresh();
        $this->assertSame([0, '2026-11-20'], [$company->pro_credits, $company->pro_exhausted_on->toDateString()]);
        Notification::assertSentTo($this->admin, ProBalanceNotice::class, fn (ProBalanceNotice $n) => $n->stage === 'empty');
        // Pas coupé en pleine tournée : la course suivante est encore comptée, le solde passe sous zéro
        $this->assertTrue($company->hasFeature(PlatformFeature::Stock));
        $this->deliver();
        $this->assertSame(-1, $this->company->fresh()->pro_credits);

        // Le lendemain : Pro arrêté, courses toujours possibles et plus rien n'est compté
        $this->travelTo(CarbonImmutable::parse('2026-11-21 09:00', 'Africa/Abidjan'));
        $this->assertFalse($this->company->fresh()->hasFeature(PlatformFeature::Stock));
        $this->assertFalse(app(Billing::class)->isRestricted($this->company->fresh()));
        $this->deliver();
        $this->assertSame(-1, $this->company->fresh()->pro_credits);
    }

    public function test_a_pack_is_bought_paid_and_added_to_the_balance_with_as_many_ai_actions(): void
    {
        $this->toDelivery();
        $this->company->forceFill(['pro_credits' => -5, 'ai_credits' => 0, 'pro_exhausted_on' => '2026-11-19'])->save();
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.pro.active', false)
            ->assertJsonCount(3, 'data.prepaid.purchases')
            ->assertJsonPath('data.prepaid.purchases.1', ['kind' => 'pro_pack', 'label' => 'Pack de 300 courses Pro', 'quantity' => 300, 'unit_price' => 20, 'total' => 6000,
                'detail' => '300 courses livrées et 300 actions Jibiat IA, sans date limite']);

        $id = $this->postJson('/api/v1/subscription/purchases', ['kind' => 'pro_pack', 'quantity' => 300])->assertCreated()
            ->assertJsonPath('data.total', 6000)->json('data.id');
        // Rien tant que le pack n'est pas payé
        $this->assertSame(-5, $this->company->fresh()->pro_credits);

        $this->pay(PlatformInvoice::findOrFail($id));

        $company = $this->company->fresh();
        // Le manque est repris sur la recharge
        $this->assertSame([295, 300, null], [$company->pro_credits, $company->ai_credits, $company->pro_exhausted_on]);
        $this->assertTrue($company->hasFeature(PlatformFeature::Stock));
        // Les achats de l'abonnement ne sont pas proposés
        $this->postJson('/api/v1/subscription/purchases', ['kind' => 'orders'])->assertUnprocessable();
    }

    public function test_low_balance_alert_is_sent_once(): void
    {
        $this->toDelivery();
        $this->company->forceFill(['pro_credits' => 21])->save();

        $this->deliver();
        $this->deliver();

        Notification::assertSentToTimes($this->admin, ProBalanceNotice::class, 1);
        Notification::assertSentTo($this->admin, ProBalanceNotice::class, fn (ProBalanceNotice $n) => $n->stage === 'low' && $n->credits === 20);
    }

    public function test_ai_actions_come_from_the_pack_balance(): void
    {
        $this->toDelivery();
        $ai = app(JibiatAi::class);
        $ai->updateSettings(['enabled' => true]);
        $this->company->forceFill(['ai_credits' => 2])->save();
        $company = $this->company->fresh();
        $feature = array_key_first(JibiatAi::FEATURES);
        $points = $ai->pointsFor($feature);

        $this->assertTrue($ai->isOn($company));
        $ai->record($company, $feature, 'claude-haiku-5-5', 100, 50);
        $this->assertSame(2 - $points, $company->fresh()->ai_credits);

        // L'IA fait partie du Pro : éteinte avec lui
        $company->forceFill(['pro_enabled' => false])->save();
        $this->assertFalse($ai->isOn($company->fresh()));
    }

    public function test_the_application_shows_the_pro_balance_its_modules_and_the_intro_once(): void
    {
        // À l'abonnement : rien sur le Pro
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonMissingPath('data.company.pro');

        $this->toDelivery();
        $pro = $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.company.pro.active', true)
            ->assertJsonPath('data.company.pro.credits', 100)
            ->assertJsonPath('data.company.pro.welcome', 100)
            ->assertJsonPath('data.company.pro.low', false)
            // Entreprise passée de l'abonnement à cette offre : le message le dit
            ->assertJsonPath('data.company.pro.intro', 'switch')
            ->json('data.company.pro');
        $this->assertContains(PlatformFeature::Automation->value, $pro['features']);
        $this->assertContains(PlatformFeature::ReturnTrips->value, $pro['features']);
        $this->assertContains(PlatformFeature::DoorPayment->value, $pro['features']);

        // Vu : il ne revient plus, pour cette personne seulement
        $this->postJson('/api/v1/subscription/pro/intro-seen')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.company.pro.intro', null);
        // Le dispatch ne gère pas l'abonnement : pas de message pour lui, mais le solde et les pastilles
        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.company.pro.intro', null)->assertJsonPath('data.company.pro.credits', 100);

        // Solde épuisé depuis hier : le Pro est à l'arrêt, ses modules restent connus (pastilles, écran « fait partie du Pro »)
        $this->company->forceFill(['pro_credits' => 0, 'pro_exhausted_on' => '2026-11-19'])->save();
        Sanctum::actingAs($this->admin->fresh());
        $stopped = $this->getJson('/api/v1/auth/me')->assertJsonPath('data.company.pro.active', false)->json('data.company');
        $this->assertContains(PlatformFeature::Stock->value, $stopped['pro']['features']);
        $this->assertNotContains(PlatformFeature::Stock->value, $stopped['features']);

        // Retour à l'abonnement puis de nouveau à la course livrée, plus tard : le message revient
        $delivery = app(DeliveryBilling::class);
        $delivery->switch($this->company->fresh(), DeliveryBilling::SUBSCRIPTION);
        $this->travel(3)->days();
        $delivery->switch($this->company->fresh(), DeliveryBilling::DELIVERY);
        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.company.pro.intro', 'switch');
    }

    public function test_a_company_signed_up_on_the_free_offer_is_welcomed(): void
    {
        $this->company->forceFill(['plan_id' => null, 'created_at' => now()])->save();
        $this->toDelivery();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.company.pro.intro', 'signup');
    }

    public function test_console_switches_a_company_both_ways_and_can_offer_deliveries(): void
    {
        Sanctum::actingAs($this->root);

        $this->putJson("/api/v1/console/companies/{$this->company->id}/billing-mode", ['billing_mode' => 'delivery'])->assertOk()
            ->assertJsonPath('data.billing_mode', 'delivery')
            ->assertJsonPath('data.pro_credits', 100)
            ->assertJsonPath('data.subscription.pro.credits', 100);
        $this->postJson("/api/v1/console/companies/{$this->company->id}/pro-credits", ['deliveries' => 50])->assertOk()
            ->assertJsonPath('data.pro_credits', 150);

        // Retour à l'abonnement dix jours plus tard : la formule reprend, facturée à partir de ce jour seulement
        $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', 'Africa/Abidjan'));
        $this->putJson("/api/v1/console/companies/{$this->company->id}/billing-mode", ['billing_mode' => 'subscription'])->assertOk()
            ->assertJsonPath('data.billing_mode', 'subscription')
            ->assertJsonPath('data.subscription.pro', null);
        $company = $this->company->fresh();
        $this->assertFalse($company->hasFeature(PlatformFeature::Stock));
        $this->assertSame(150, $company->pro_credits);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 01:30', 'Africa/Abidjan'));
        $november = app(Billing::class)->invoiceFor($company, '2026-11');
        $this->assertSame(['2026-11-30', '2026-11-30'], [$november->period_start->toDateString(), $november->period_end->toDateString()]);
    }

    public function test_console_settings_hold_the_default_mode_and_the_packs(): void
    {
        Sanctum::actingAs($this->root);

        $this->getJson('/api/v1/console/settings')->assertOk()
            ->assertJsonPath('data.delivery.default_mode', 'subscription')
            ->assertJsonPath('data.delivery.welcome', 100)
            ->assertJsonCount(3, 'data.delivery.packs');

        $this->putJson('/api/v1/console/settings', ['delivery' => ['default_mode' => 'delivery', 'welcome' => 50, 'packs' => [
            ['deliveries' => 5000, 'price' => 60000], ['deliveries' => 200, 'price' => 4000],
        ]]])->assertOk()
            ->assertJsonPath('data.delivery.default_mode', 'delivery')
            ->assertJsonPath('data.delivery.packs', [['deliveries' => 200, 'price' => 4000], ['deliveries' => 5000, 'price' => 60000]]);

        // Entreprise créée dans la console sans formule : à la course livrée, avec les courses offertes
        $id = $this->postJson('/api/v1/companies', ['name' => 'Nouvelle Agence'])->assertCreated()->json('data.id');
        $created = Company::findOrFail($id);
        $this->assertSame(['delivery', 50], [$created->billing_mode, $created->pro_credits]);
        // Les entreprises déjà là ne changent pas
        $this->assertSame('subscription', $this->company->fresh()->billing_mode);
    }
}

<?php

namespace Tests\Feature\Api;

use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Enums\WebhookEvent;
use App\Models\ApiKey;
use App\Models\Hub;
use App\Models\IncidentReason;
use App\Models\Merchant;
use App\Models\MerchantLedgerEntry;
use App\Models\MerchantPaymentMethod;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Product;
use App\Models\StockArrival;
use App\Models\User;
use App\Models\WebhookSubscription;
use App\Notifications\StockArrivalNotice;
use App\Services\Merchants\PlaceName;
use App\Services\Stock\StockArrivals;
use App\Services\Stock\StockKeeper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\Validator;
use Jibiat\Socle\Contract\Contract;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Contrat avec Jibiat Marchand (habibou84/socle, contract/v1) : les vraies réponses de l'API publique et les vrais
 * webhooks envoyés respectent les schémas partagés. Un champ retiré, renommé ou d'un autre type casse ce test.
 */
class PublicContractTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        config(['services.webhooks.allow_private_targets' => true]);
        [, $this->key] = ApiKey::issue($this->merchant, 'Jibiat Marchand', ['orders:read', 'orders:write', 'webhooks:write', 'payouts:read', 'payouts:write', 'stock:read', 'stock:write'], $this->merchantUser);
    }

    private function api(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->json($method, '/api/public/v1/'.$uri, $data, ['Authorization' => 'Bearer '.$this->key, 'X-Client-App' => 'jibiat-marchand', ...$headers]);
    }

    private function assertContract(string $schema, mixed $data, string $what = ''): void
    {
        $this->assertSame([], Contract::validate($schema, $data), trim("{$schema} {$what}"));
    }

    private function move(Order $order, User $actor, string $status, array $extra = []): void
    {
        Sanctum::actingAs($actor);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => $status, ...$extra])->assertOk();
        $this->app['auth']->forgetGuards();
    }

    private function pickedUp(): Order
    {
        $order = $this->createOrder(['items_amount' => 15000]);
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'pickup', 'courier_id' => $this->courierA->id])->assertOk();
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'delivery', 'courier_id' => $this->courierB->id])->assertOk();
        $this->move($order, $this->courierA->user, 'picked_up');

        return $order->fresh();
    }

    private function failed(): Order
    {
        $order = $this->pickedUp();
        $this->move($order, $this->courierB->user, 'out_for_delivery');
        $reason = IncidentReason::where('applies_to', '!=', 'pickup')->where('requires_date', false)->where('triggers_return', false)->first();
        $this->move($order, $this->courierB->user, 'delivery_failed', ['incident_reason_id' => $reason->id]);

        return $order->fresh();
    }

    public function test_statuses_and_events_are_those_of_the_contract(): void
    {
        $this->assertSame(Contract::ORDER_STATUSES, OrderStatus::values(OrderStatus::cases()));
        $this->assertSame(Contract::WEBHOOK_EVENTS, WebhookEvent::values());
        $this->api('GET', 'me')->assertJsonPath('data.webhook_events', Contract::WEBHOOK_EVENTS);
    }

    public function test_order_responses_follow_the_contract_at_every_step(): void
    {
        Storage::fake('local');
        $created = $this->api('POST', 'orders', [
            'merchant_reference' => '#1001-1', 'recipient_name' => 'Fatou Diallo', 'recipient_phone' => '0506070809',
            'delivery_zone_id' => $this->yopougon->id, 'pickup_zone_id' => $this->cocody->id, 'pickup_address' => 'Riviera 2',
            'items_amount' => 31500, 'delivery_scheduled_date' => today()->addDay()->toDateString(),
        ], ['Idempotency-Key' => 'contract-1'])->assertCreated();
        $this->assertContract('order-response', $created->json(), 'création');
        $code = $created->json('data.tracking_code');

        $this->assertContract('order-response', $this->api('PATCH', "orders/{$code}", ['delivery_landmark' => 'Portail bleu'])->assertOk()->json(), 'modification');
        $this->assertContract('order-list', $this->api('GET', 'orders')->assertOk()->json());

        // Récupérée, en échec (décision attendue), reportée, retour demandé, livrée avec photo
        $this->assertContract('order-response', $this->api('GET', 'orders/'.$this->pickedUp()->tracking_code)->json(), 'récupérée');
        $failed = $this->failed();
        $this->assertContract('order-response', $this->api('GET', "orders/{$failed->tracking_code}")->assertJsonPath('data.needs_decision', true)->json(), 'en échec');
        $this->assertContract('order-response', $this->api('POST', "orders/{$failed->tracking_code}/decision", ['decision' => 'redeliver', 'date' => today()->addDay()->toDateString()])->assertOk()->json(), 'reportée');
        $this->assertContract('order-response', $this->api('POST', 'orders/'.$this->failed()->tracking_code.'/decision', ['decision' => 'return'])->assertOk()->json(), 'retour');
        $this->assertContract('order-response', $this->api('POST', 'orders/'.$this->pickedUp()->tracking_code.'/return-request')->assertOk()->assertJsonPath('data.return_cause', 'merchant')->json(), 'retour demandé');

        $delivered = $this->pickedUp();
        $this->move($delivered, $this->courierB->user, 'out_for_delivery');
        $delivered->refresh();
        $this->move($delivered, $this->courierB->user, 'delivered', ['delivery_code' => $delivered->delivery_code, 'collected_amount' => $delivered->cod_amount]);
        Storage::disk('local')->put("orders/{$delivered->id}/colis.jpg", UploadedFile::fake()->image('colis.jpg')->getContent());
        OrderAttachment::create(['order_id' => $delivered->id, 'type' => 'photo_delivery', 'disk' => 'local', 'path' => "orders/{$delivered->id}/colis.jpg", 'mime_type' => 'image/jpeg']);
        $response = $this->api('GET', "orders/{$delivered->tracking_code}")->assertJsonPath('data.status', 'delivered')->assertJsonCount(1, 'data.proof.photos');
        $this->assertContract('order-response', $response->json(), 'livrée');
        $this->assertTrue($response->json('data.ratings.can_rate'));

        // Contrat 1.3 : le marchand note le livreur
        $rated = $this->api('POST', "orders/{$delivered->tracking_code}/rating", ['score' => 4, 'tags' => ['pickup_on_time', 'careful'], 'comment' => 'Appeler avant'])->assertOk()
            ->assertJsonPath('data.ratings.can_rate', false)
            ->assertJsonPath('data.ratings.merchant.score', 4)
            ->assertJsonPath('data.ratings.merchant.tags', ['pickup_on_time', 'careful']);
        $this->assertContract('order-response', $rated->json(), 'notée');
        $this->api('POST', "orders/{$delivered->tracking_code}/rating", ['score' => 5])->assertUnprocessable();
        $this->api('POST', "orders/{$delivered->tracking_code}/rating", ['score' => 5, 'tags' => ['inconnue']])->assertJsonValidationErrors('tags.0');
    }

    public function test_a_reassigned_parcel_follows_the_contract(): void
    {
        $returning = $this->failed();
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$returning->id}/return-request")->assertSuccessful();
        $waiting = $this->createOrder(['description' => $returning->description]);
        $this->postJson("/api/v1/orders/{$returning->id}/reassign", ['order_id' => $waiting->id])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->assertContract('order-response', $this->api('GET', "orders/{$returning->tracking_code}")
            ->assertJsonPath('data.status', 'reassigned')->assertJsonPath('data.reassigned_to', $waiting->tracking_code)->json(), 'réaffectée');
        $this->assertContract('order-response', $this->api('GET', "orders/{$waiting->tracking_code}")
            ->assertJsonPath('data.status', 'picked_up')->assertJsonPath('data.reassigned_from', $returning->tracking_code)->json(), 'repris');
    }

    public function test_account_and_reference_responses_follow_the_contract(): void
    {
        $this->assertContract('me', $this->api('GET', 'me')->assertOk()->json());
        $report = Contract::example('merchant-app')['data'];
        unset($report['reported_at']);
        $this->assertContract('merchant-app', $this->api('PUT', 'merchant-app', $report)->assertOk()->json());
        $this->assertContract('zones', $this->api('GET', 'zones')->assertOk()->json());
        $this->assertContract('delivery-day', $this->api('GET', 'delivery-day')->assertOk()->json());
        $this->assertContract('quote', $this->api('POST', 'quotes', ['delivery_zone_id' => $this->yopougon->id, 'pickup_zone_id' => $this->cocody->id])->assertOk()->json());
        $this->assertContract('webhook-created', $this->api('POST', 'webhooks', ['url' => 'https://awa.jibiat-marchand.com/webhooks/carriers/abc', 'events' => Contract::WEBHOOK_EVENTS])->assertCreated()->json());
        $this->assertContract('error', $this->api('POST', 'orders', [], ['Idempotency-Key' => 'contract-err'])->assertStatus(422)->json(), 'validation');
        $this->assertContract('error', $this->api('GET', 'orders/LV-INCONNU')->assertNotFound()->json(), 'introuvable');

        // Reversement payé : liste, détail et webhook
        $hooks = $this->captureWebhooks(['payout.paid']);
        MerchantLedgerEntry::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'type' => 'adjustment', 'amount' => 5000, 'description' => 'Test']);
        Sanctum::actingAs($this->admin);
        $payoutId = $this->postJson('/api/v1/finance/payouts', ['merchant_id' => $this->merchant->id])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/finance/payouts/{$payoutId}/pay", ['method' => 'wave'])->assertOk();
        $this->app['auth']->forgetGuards();

        $list = $this->api('GET', 'payouts?status=paid')->assertOk()->assertJsonCount(1, 'data');
        $this->assertContract('payout-list', $list->json());
        $this->assertContract('payout', $this->api('GET', 'payouts/'.$list->json('data.0.reference'))->assertOk()->json());
        $this->assertSame(['payout.paid'], array_column($hooks(), 'event'));
        $this->assertContract('payout-webhook', $hooks()[0]);
    }

    public function test_money_responses_follow_the_contract(): void
    {
        $this->assertContract('payment-method-list', $this->api('GET', 'payment-methods')->assertOk()->assertJsonCount(0, 'data')->json());
        $this->assertContract('balance', $this->api('GET', 'balance')->assertOk()->assertJsonPath('data.preferred_payment_method', null)->json());

        $wave = $this->api('POST', 'payment-methods', ['type' => 'wave', 'number' => '07 09 98 08 85', 'holder_name' => 'Awa Koné'])->assertCreated();
        $this->assertContract('payment-method-response', $wave->json());
        $bank = $this->api('POST', 'payment-methods', ['type' => 'bank', 'number' => 'ci008 01234 000123456789 55', 'bank_name' => 'SGCI']);
        $this->assertContract('payment-method-response', $bank->assertCreated()->json());
        $this->assertContract('payment-method-response', $this->api('PATCH', 'payment-methods/'.$bank->json('data.id'), ['holder_name' => 'Boutique Awa'])->assertOk()->json());
        $this->assertContract('payment-method-response', $this->api('POST', 'payment-methods/'.$bank->json('data.id').'/preferred')->assertOk()->json());
        $this->assertContract('payment-method-list', $this->api('GET', 'payment-methods')->assertOk()->assertJsonCount(2, 'data')->json());
        $this->assertSame(array_keys(Contract::PAYMENT_METHOD_TYPES), array_map(fn ($t) => $t->value, MerchantPaymentMethod::TYPES));
        $this->assertSame(array_keys(Contract::BALANCE_ENTRY_TYPES), array_map(fn ($t) => $t->value, LedgerEntryType::cases()));

        // Une course livrée, l'argent versé à la caisse, un reversement payé : solde et mouvements réels
        $order = $this->pickedUp();
        $this->move($order, $this->courierB->user, 'out_for_delivery');
        $this->move($order, $this->courierB->user, 'delivered', ['collected_amount' => $order->cod_amount]);
        $this->assertContract('balance', $this->api('GET', 'balance')->assertOk()->json());
        $entries = $this->api('GET', 'balance/entries?unpaid=1')->assertOk();
        $this->assertContract('balance-entries', $entries->json());
        $this->assertNotEmpty($entries->json('data'));
        foreach ($entries->json('data') as $entry) {
            $this->assertSame(Contract::BALANCE_ENTRY_TYPES[$entry['type']], $entry['type_label']);
        }
    }

    public function test_a_returning_parcel_leaves_with_a_new_order(): void
    {
        $hooks = $this->captureWebhooks(Contract::ORDER_EVENTS);
        $refused = $this->pickedUp();
        $refused->forceFill(['description' => '1 × Robe wax M'])->save();
        $this->move($refused, $this->courierB->user, 'out_for_delivery');
        $this->move($refused, $this->courierB->user, 'delivery_failed', ['incident_reason_id' => IncidentReason::where('code', 'refused')->value('id')]);
        $other = $this->pickedUp();

        // La liste : le colis refusé, par son code de suivi ; filtrée par article
        $list = $this->api('GET', 'returning-parcels')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.tracking_code', $refused->tracking_code);
        $this->assertContract('returning-parcel-list', $list->json());
        $this->assertArrayNotHasKey('id', $list->json('data.0'));
        $this->api('GET', 'returning-parcels?description='.urlencode('robe wax m'))->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'returning-parcels?'.http_build_query(['items' => [['label' => 'Sac']]]))->assertOk()->assertJsonCount(0, 'data');

        $base = [
            'recipient_name' => 'Mme Bamba', 'recipient_phone' => '0700000002', 'delivery_address' => 'Angré 8e tranche',
            'delivery_zone_id' => $this->yopougon->id, 'pickup_zone_id' => $this->cocody->id, 'pickup_address' => 'Boutique', 'pickup_phone' => '0700000001',
            'description' => '1 × Robe wax M', 'items_amount' => 15000,
        ];
        $count = Order::count();
        // Un colis qui n'est pas en retour, ou un code inconnu : refusé, rien n'est créé
        $this->api('POST', 'orders', [...$base, 'reuse_tracking_code' => $other->tracking_code], ['Idempotency-Key' => 'reuse-1'])->assertUnprocessable();
        $this->api('POST', 'orders', [...$base, 'reuse_tracking_code' => 'LV-INCONNU'], ['Idempotency-Key' => 'reuse-2'])->assertJsonValidationErrors('reuse_tracking_code');
        $this->assertSame($count, Order::count());

        $created = $this->api('POST', 'orders', [...$base, 'reuse_tracking_code' => strtolower($refused->tracking_code)], ['Idempotency-Key' => 'reuse-3'])
            ->assertCreated()->assertJsonPath('data.status', 'picked_up')->assertJsonPath('data.reassigned_from', $refused->tracking_code);
        $this->assertContract('order-response', $created->json());
        $this->assertSame($this->courierB->id, Order::firstWhere('tracking_code', $created->json('data.tracking_code'))->held_by_courier_id);

        // La course d'origine se termine « Réaffecté », le marchand l'apprend par webhook
        $this->api('GET', 'orders/'.$refused->tracking_code)->assertJsonPath('data.status', 'reassigned')->assertJsonPath('data.reassigned_to', $created->json('data.tracking_code'));
        $this->api('GET', 'returning-parcels')->assertOk()->assertJsonCount(0, 'data');
        $reassigned = collect($hooks())->first(fn ($h) => ($h['data']['order']['tracking_code'] ?? null) === $refused->tracking_code && ($h['data']['order']['status'] ?? null) === 'reassigned');
        $this->assertNotNull($reassigned);
        $this->assertContract('order-webhook', $reassigned);
    }

    public function test_stock_at_the_warehouse_follows_the_contract(): void
    {
        $hooks = $this->captureWebhooks(['stock.low']);
        $this->assertSame(array_keys(Contract::STOCK_MOVEMENT_TYPES), array_map(fn ($t) => $t->value, StockMovementType::cases()));
        foreach (StockMovementType::cases() as $type) {
            $this->assertSame(Contract::STOCK_MOVEMENT_TYPES[$type->value], $type->label());
        }

        // Le marchand déclare ce qu'il dépose : produit sans stock, référence unique chez lui
        $created = $this->api('POST', 'products', ['name' => 'Robe wax M', 'sku' => 'ROBE-WAX-M', 'price' => 15000, 'low_stock_threshold' => 3])
            ->assertCreated()->assertJsonPath('data.available', 0)->assertJsonPath('data.levels', []);
        $this->assertContract('product-response', $created->json());
        $this->api('POST', 'products', ['name' => 'Autre', 'sku' => 'ROBE-WAX-M'])->assertJsonValidationErrors('sku');
        $id = $created->json('data.id');
        $this->assertContract('product-response', $this->api('PATCH', "products/{$id}", ['low_stock_threshold' => 5])->assertOk()->assertJsonPath('data.low_stock_threshold', 5)->json());

        // L'entreprise enregistre le dépôt à l'entrepôt, puis un retrait qui fait passer sous le seuil
        $product = Product::findOrFail($id);
        $hub = Hub::create(['company_id' => $this->company->id, 'name' => 'Entrepôt Cocody', 'zone_id' => $this->cocody->id, 'is_active' => true]);
        $keeper = app(StockKeeper::class);
        $location = $keeper->location($this->merchant, $hub);
        $keeper->receive($this->dispatcher, $product, $location, 12, 'Dépôt du lundi');
        $keeper->withdraw($this->dispatcher, $product, $location, 8);

        $list = $this->api('GET', 'products')->assertOk()->assertJsonPath('data.0.available', 4)->assertJsonPath('data.0.is_low', true)->assertJsonPath('data.0.levels.0.hub_id', $hub->id);
        $this->assertContract('product-list', $list->json());
        $movements = $this->api('GET', "stock/movements?product_id={$id}&hub_id={$hub->id}")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.type', 'withdrawal')->assertJsonPath('data.0.on_hand_change', -8)->assertJsonPath('data.1.note', 'Dépôt du lundi')->assertJsonPath('data.1.hub_id', $hub->id);
        $this->assertContract('stock-movement-list', $movements->json());

        $low = collect($hooks())->firstWhere('event', 'stock.low');
        $this->assertNotNull($low);
        $this->assertContract('stock-webhook', $low);
        $this->assertSame(4, $low['data']['product']['available']);

        // Le produit d'un autre marchand est introuvable ; sans la portée, rien ne s'écrit
        $foreign = Product::create(['merchant_id' => Merchant::factory()->create(['company_id' => $this->company->id])->id, 'name' => 'Ailleurs']);
        $this->api('PATCH', "products/{$foreign->id}", ['name' => 'À moi'])->assertNotFound();
        [, $readOnly] = ApiKey::issue($this->merchant, 'Lecture', ['stock:read'], $this->merchantUser);
        $this->json('POST', '/api/public/v1/products', ['name' => 'Sac'], ['Authorization' => 'Bearer '.$readOnly])->assertForbidden();
    }

    public function test_a_stock_arrival_is_announced_then_counted_and_sent_back(): void
    {
        $hooks = $this->captureWebhooks(['stock.arrival_received']);
        $hub = Hub::create(['company_id' => $this->company->id, 'name' => 'Entrepôt Cocody', 'zone_id' => $this->cocody->id, 'is_active' => true]);
        $robe = $this->api('POST', 'products', ['name' => 'Robe wax M', 'sku' => 'ROBE-WAX-M'])->assertCreated()->json('data.id');
        $body = $this->api('POST', 'products', ['name' => 'Body coton', 'sku' => 'BODY-COTON'])->assertCreated()->json('data.id');

        // Le marchand annonce son dépôt (sans entrepôt : celui de l'entreprise), puis le corrige
        $announced = $this->api('POST', 'stock/arrivals', ['expected_date' => today()->addDay()->toDateString(), 'note' => 'Je passe vers 10 h',
            'lines' => [['product_id' => $robe, 'quantity' => 20], ['product_id' => $body, 'quantity' => 6]]])
            ->assertCreated()->assertJsonPath('data.status', 'announced')->assertJsonPath('data.hub.id', $hub->id)->assertJsonPath('data.announced_total', 26)
            ->assertJsonPath('data.received_total', null)->assertJsonPath('data.lines.0.received', null);
        $this->assertContract('stock-arrival-response', $announced->json());
        $id = $announced->json('data.id');
        $this->assertContract('stock-arrival-response', $this->api('PATCH', "stock/arrivals/{$id}", ['lines' => [['product_id' => $robe, 'quantity' => 10], ['product_id' => $body, 'quantity' => 6]]])
            ->assertOk()->assertJsonPath('data.announced_total', 16)->json());
        $this->assertDatabaseHas('notifications', ['type' => StockArrivalNotice::class]);

        // Produit d'un autre marchand, date passée : refusés
        $foreign = Product::create(['merchant_id' => Merchant::factory()->create(['company_id' => $this->company->id])->id, 'name' => 'Ailleurs']);
        $this->api('POST', 'stock/arrivals', ['expected_date' => today()->toDateString(), 'lines' => [['product_id' => $foreign->id, 'quantity' => 1]]])->assertStatus(422);
        $this->api('POST', 'stock/arrivals', ['expected_date' => today()->subDay()->toDateString(), 'lines' => [['product_id' => $robe, 'quantity' => 1]]])->assertJsonValidationErrors('expected_date');

        // L'agent compte : une robe de moins, l'écart doit être expliqué
        $arrival = StockArrival::with('lines')->findOrFail($id);
        $counts = ['lines' => [['id' => $arrival->lines[0]->id, 'received' => 9], ['id' => $arrival->lines[1]->id, 'received' => 6]]];
        Sanctum::actingAs($this->userWithRole(Role::HubAgent));
        $this->getJson('/api/v1/stock/arrivals')->assertOk()->assertJsonPath('data.0.reference', $arrival->reference())->assertJsonPath('counts.announced', 1);
        $this->postJson("/api/v1/stock/arrivals/{$id}/receive", $counts)->assertStatus(422);
        $this->postJson("/api/v1/stock/arrivals/{$id}/receive", $counts + ['difference_note' => '1 robe tachée, rendue à la boutique'])->assertOk()
            ->assertJsonPath('data.status', 'received')->assertJsonPath('data.received_total', 15);
        $this->postJson("/api/v1/stock/arrivals/{$id}/receive", $counts)->assertStatus(422);
        $this->app['auth']->forgetGuards();

        // Le stock de l'entrepôt a les quantités comptées ; la boutique reçoit l'arrivage compté
        $onHand = collect($this->api('GET', 'products')->json('data'))->map(fn ($p) => $p['levels'][0]['on_hand'] ?? 0)->sort()->values()->all();
        $this->assertSame([6, 9], $onHand);
        $hook = collect($hooks())->firstWhere('event', 'stock.arrival_received');
        $this->assertContract('stock-arrival-webhook', $hook);
        $this->assertSame([9, '1 robe tachée, rendue à la boutique'], [$hook['data']['arrival']['lines'][0]['received'], $hook['data']['arrival']['difference_note']]);
        $this->assertContract('stock-arrival-list', $this->api('GET', 'stock/arrivals')->assertOk()->assertJsonCount(1, 'data')->json());
        $this->api('POST', "stock/arrivals/{$id}/cancel")->assertStatus(422);

        // Un arrivage annoncé s'annule ; en retard, les agents sont prévenus une seule fois
        $other = $this->api('POST', 'stock/arrivals', ['expected_date' => today()->toDateString(), 'lines' => [['product_id' => $body, 'quantity' => 2]]])->json('data.id');
        $this->assertContract('stock-arrival-response', $this->api('POST', "stock/arrivals/{$other}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled')->json());
        $late = $this->api('POST', 'stock/arrivals', ['expected_date' => today()->toDateString(), 'lines' => [['product_id' => $body, 'quantity' => 2]]])->json('data.id');
        $this->travel(2)->days();
        $this->assertSame([1, 0], [app(StockArrivals::class)->notifyLate(), app(StockArrivals::class)->notifyLate()]);
        $this->api('GET', 'stock/arrivals?status=announced')->assertJsonPath('data.0.id', $late)->assertJsonPath('data.0.is_late', true);
    }

    public function test_reports_follow_the_contract(): void
    {
        // Rien encore : les taux sont nuls, le contrat tient
        $empty = $this->api('GET', 'reports/deliveries')->assertOk()->assertJsonPath('data.delivered', 0)->assertJsonPath('data.first_attempt_rate', null)->assertJsonPath('data.zones', []);
        $this->assertContract('report-deliveries', $empty->json());

        // Une course livrée au premier passage, une autre en échec
        $order = $this->pickedUp();
        $this->move($order, $this->courierB->user, 'out_for_delivery');
        $this->move($order, $this->courierB->user, 'delivered', ['collected_amount' => $order->cod_amount]);
        $this->failed();

        $summary = $this->api('GET', 'reports/summary')->assertOk()->assertJsonPath('data.counts.total', 2)->assertJsonPath('data.counts.delivered', 1)->assertJsonPath('data.counts.failed', 1);
        $this->assertContract('report-summary', $summary->json());
        $quality = $this->api('GET', 'reports/deliveries')->assertOk()->assertJsonPath('data.delivered', 1)->assertJsonPath('data.failed_attempts', 1)
            ->assertJsonPath('data.failure_reasons.0.count', 1)->assertJsonPath('data.zones.0.delivered', 1)->assertJsonPath('data.zones.0.failed', 1);
        $this->assertEquals(100, $quality->json('data.first_attempt_rate'));
        $this->assertContract('report-deliveries', $quality->json());

        $this->api('GET', 'reports/deliveries?from=2020-01-01&to=2022-01-01')->assertJsonValidationErrors('from');
    }

    public function test_merchant_settings_follow_the_contract(): void
    {
        // Lieu de ramassage : adresse et repère changés seuls ; la position cherche la zone, sans la changer d'office
        $this->assertContract('pickup-location', $this->api('GET', 'pickup-location')->assertOk()->json());
        $updated = $this->api('PUT', 'pickup-location', ['address' => 'Rue des jardins', 'landmark' => 'Face pharmacie'])->assertOk()
            ->assertJsonPath('data.address', 'Rue des jardins')->assertJsonPath('data.zone.id', $this->merchant->pickup_zone_id);
        $this->assertContract('pickup-location', $updated->json());
        $this->mock(PlaceName::class)->shouldReceive('at')->andReturn(['name' => $this->yopougon->name]);
        $moved = $this->api('PUT', 'pickup-location', ['lat' => 5.34, 'lng' => -4.08])->assertOk()->assertJsonPath('data.lat', 5.34)->assertJsonPath('data.detected_zone.id', $this->yopougon->id);
        $this->assertContract('pickup-location', $moved->json());
        $this->assertNotSame($this->yopougon->id, $this->merchant->fresh()->pickup_zone_id);
        $this->api('PUT', 'pickup-location', ['lat' => 5.34, 'lng' => -4.08, 'zone_id' => $this->cocody->id])->assertJsonValidationErrors('zone_id');
        $this->api('PUT', 'pickup-location', ['lat' => 5.34, 'lng' => -4.08, 'zone_id' => $this->yopougon->id])->assertOk()->assertJsonPath('data.zone.id', $this->yopougon->id)->assertJsonPath('data.detected_zone', null);
        $this->assertSame('Rue des jardins', $this->merchant->fresh()->pickup_address);

        // Étiquettes groupées : un lien signé, dans l'ordre demandé ; l'annulée et l'inconnue sont signalées
        $first = $this->createOrder();
        $second = $this->createOrder();
        $cancelled = $this->createOrder();
        $cancelled->forceFill(['status' => OrderStatus::Cancelled])->save();
        $batch = $this->api('POST', 'labels', ['tracking_codes' => [strtolower($second->tracking_code), $first->tracking_code, $cancelled->tracking_code, 'LV-INCONNU']])
            ->assertOk()->assertJsonPath('data.count', 2)->assertJsonPath('data.missing', [$cancelled->tracking_code, 'LV-INCONNU']);
        $this->assertContract('label-batch', $batch->json());
        $this->assertMatchesRegularExpression('#/etiquettes-partagees/([0-9.]+)/(\d+)/([0-9a-f]+)$#', $batch->json('data.url'), 'lien');
        preg_match('#/etiquettes-partagees/([0-9.]+)/(\d+)/([0-9a-f]+)$#', $batch->json('data.url'), $m);
        $this->assertSame("{$second->id}.{$first->id}", $m[1]);
        $this->getJson("/api/public/v1/labels-batch/{$m[1]}?expires={$m[2]}&signature={$m[3]}")->assertOk()
            ->assertJsonCount(2, 'data.orders')->assertJsonPath('data.orders.0.tracking_code', $second->tracking_code)->assertJsonPath('data.company.name', $this->company->name);
        // Une course ajoutée au lien : la signature ne tient plus
        $this->getJson("/api/public/v1/labels-batch/{$m[1]}.{$cancelled->id}?expires={$m[2]}&signature={$m[3]}")->assertForbidden();
        $this->assertContract('label-batch', $this->api('POST', 'labels', ['tracking_codes' => ['LV-INCONNU']])->assertOk()->assertJsonPath('data.url', null)->json());

        // Rythme du point : rien d'actif au départ, puis le point du soir
        $this->assertContract('report-schedule', $this->api('GET', 'report-schedule')->assertOk()->assertJsonPath('data.reports.daily.active', false)->json());
        $schedule = $this->api('PUT', 'report-schedule', ['reports' => ['daily' => ['active' => true, 'send_time' => '18:30']]])->assertOk()
            ->assertJsonPath('data.reports.daily.active', true)->assertJsonPath('data.reports.daily.send_time', '18:30')->assertJsonPath('data.reports.weekly.active', false);
        $this->assertContract('report-schedule', $schedule->json());
        $this->api('PUT', 'report-schedule', ['reports' => ['monthly' => ['active' => true, 'send_time' => '18:30']]])->assertJsonValidationErrors('reports');
    }

    /**
     * Les schémas des envois (contrat 1.23) décrivent exactement ce que l'API valide : mêmes champs, mêmes champs
     * obligatoires, pour chaque route d'écriture. Une règle ajoutée ou retirée ici sans le contrat casse ce test.
     */
    public function test_request_schemas_describe_what_the_api_validates(): void
    {
        $order = $this->createOrder();
        $product = Product::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'name' => 'Robe wax', 'sku' => 'ROBE-1']);
        $method = MerchantPaymentMethod::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'type' => 'wave', 'number' => '+2250709980885']);

        // Règles vues par le validateur pendant l'appel
        $rules = [];
        $this->app['validator']->resolver(function ($translator, $data, $given, $messages, $attributes) use (&$rules) {
            foreach ($given as $field => $rule) {
                $rules[$field] = array_map(fn ($r) => is_object($r) ? class_basename($r) : (string) $r, is_string($rule) ? explode('|', $rule) : (array) $rule);
            }

            return new Validator($translator, $data, $given, $messages, $attributes);
        });
        // Champs de l'application de l'entreprise, jamais ouverts à une clé de marchand
        $internal = ['merchant_id', 'reuse_order_id'];

        $documented = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/public/v1/'))
            ->flatMap(fn ($r) => collect($r->methods())->intersect(['POST', 'PUT', 'PATCH'])
                ->map(fn ($m) => $m.' /'.str_replace('{trackingCode}', '{tracking_code}', substr($r->uri(), strlen('api/public/v1/')))))
            ->sort()->values()->all();
        $this->assertSame($documented, collect(Contract::REQUESTS)->keys()->sort()->values()->all());

        foreach (Contract::REQUESTS as $route => $name) {
            [$verb, $path] = explode(' ', $route);
            $uri = ltrim(str_replace(['{tracking_code}', '{method}', '{product}', '{reference}', '{arrival}'], [$order->tracking_code, $method->id, $product->id, 'R-0000', '999999'], $path), '/');
            $rules = [];
            $this->api($verb, $uri, [], ['Idempotency-Key' => 'schema-'.md5($route)]);
            if ($name === null) {
                $this->assertSame([], $rules, $route);

                continue;
            }
            // Champs refusés à une clé de marchand (montants calculés par l'entreprise, nouveau marchand) : hors contrat
            $refused = collect($rules)->filter(fn (array $r) => in_array('ProhibitedIf', $r, true))->keys()->merge($internal)->all();
            $validated = collect($rules)->reject(fn (array $r, string $field) => in_array(explode('.', $field)[0], $refused, true) || str_ends_with($field, '.*'));
            $schema = Contract::requestSchema($name);
            $this->assertEqualsCanonicalizing($validated->keys()->all(), $this->schemaFields($schema), $route);
            $required = $validated->filter(fn (array $r, string $field) => ! str_contains($field, '.') && in_array('required', $r, true) && ! in_array('sometimes', $r, true))->keys()->all();
            $this->assertEqualsCanonicalizing($required, $schema['required'] ?? [], "{$route} : champs obligatoires");
        }
    }

    /**
     * Champs d'un schéma d'envoi, écrits comme les règles de validation (« items.*.quantity », « reports.*.active »)
     *
     * @return list<string>
     */
    private function schemaFields(array $schema, string $prefix = ''): array
    {
        $fields = [];
        foreach ($schema['properties'] ?? [] as $key => $sub) {
            // Rythmes du point : « daily » et « weekly » sont validés ensemble (reports.*)
            $name = $prefix === 'reports.' ? '*' : $key;
            if ($name !== '*') {
                $fields[] = $prefix.$name;
            }
            array_push($fields, ...$this->schemaFields($sub, $prefix.$name.'.'), ...$this->schemaFields($sub['items'] ?? [], $prefix.$name.'.*.'));
        }

        return array_values(array_unique($fields));
    }

    public function test_tariffs_and_a_quote_from_a_departure_place_follow_the_contract(): void
    {
        $this->cocody->update(['place_code' => 'abidjan-cocody']);
        $this->yopougon->update(['place_code' => 'abidjan-yopougon']);

        // Sans point de départ : depuis le lieu de ramassage du marchand
        $response = $this->api('GET', 'tariffs')->assertOk();
        $this->assertSame([], Contract::validate('tariffs', $response->json()));
        $response->assertJsonPath('data.defined', true)->assertJsonPath('data.pickup.covered', true);

        $response = $this->api('GET', 'tariffs?pickup_place=abidjan-cocody-angre')->assertOk();
        $this->assertSame([], Contract::validate('tariffs', $response->json()));
        $this->assertSame(1500, collect($response->json('data.lines'))->firstWhere('zone', 'Yopougon')['price']);

        // Devis depuis un point de départ donné par son code
        $this->api('POST', 'quotes', ['pickup_place' => 'abidjan-cocody-angre', 'delivery_place' => 'abidjan-yopougon'])
            ->assertOk()->assertJsonPath('data.total', 1500);

        // L'entreprise ne ramasse pas là : refus sur le point de départ
        $this->api('POST', 'quotes', ['pickup_place' => 'abidjan-marcory', 'delivery_place' => 'abidjan-yopougon'])
            ->assertStatus(422)->assertJsonValidationErrors('pickup_place');
        $this->cocody->update(['is_pickup' => false]);
        $this->api('POST', 'quotes', ['pickup_place' => 'abidjan-cocody-angre', 'delivery_place' => 'abidjan-yopougon'])
            ->assertStatus(422)->assertJsonValidationErrors('pickup_place');
        $this->api('GET', 'tariffs?pickup_place=abidjan-cocody-angre')->assertOk()->assertJsonPath('data.pickup.covered', false);
    }

    public function test_webhooks_sent_follow_the_contract(): void
    {
        $hooks = $this->captureWebhooks(Contract::ORDER_EVENTS);

        $order = $this->pickedUp();
        $this->api('PATCH', "orders/{$order->tracking_code}", ['delivery_landmark' => 'Portail bleu'])->assertOk();
        $this->move($order, $this->courierB->user, 'out_for_delivery');
        $reason = IncidentReason::where('applies_to', '!=', 'pickup')->where('requires_date', false)->where('triggers_return', false)->first();
        $this->move($order, $this->courierB->user, 'delivery_failed', ['incident_reason_id' => $reason->id]);
        $this->api('POST', "orders/{$order->tracking_code}/decision", ['decision' => 'redeliver', 'date' => today()->addDay()->toDateString()])->assertOk();

        $sent = $hooks();
        $this->assertEqualsCanonicalizing(Contract::ORDER_EVENTS, collect($sent)->pluck('event')->unique()->values()->all());
        foreach ($sent as $payload) {
            $this->assertContract('order-webhook', $payload, $payload['event']);
        }
    }

    /**
     * Abonne Jibiat Marchand aux événements et renvoie, à la demande, les corps réellement envoyés (signés).
     *
     * @param  list<string>  $events
     * @return callable(): list<array<string, mixed>>
     */
    private function captureWebhooks(array $events): callable
    {
        WebhookSubscription::create([
            'company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'url' => 'https://awa.jibiat-marchand.com/hook',
            'events' => $events, 'secret' => 'whsec_contract', 'is_active' => true,
        ]);
        Http::fake(['awa.jibiat-marchand.com/*' => Http::response('ok')]);

        return fn () => Http::recorded(fn (Request $r) => str_contains($r->url(), 'awa.jibiat-marchand.com/hook'))
            ->map(fn (array $pair) => json_decode($pair[0]->body(), true))->values()->all();
    }
}

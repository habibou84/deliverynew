<?php

namespace Tests\Feature\Api;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Order;
use App\Models\Plan;
use App\Models\WebhookSubscription;
use App\Services\Couriers\LiveAvailability;
use App\Services\Orders\OrderDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Jibiat\Socle\Contract\Contract;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Disponibilité en direct pour les e-commerçants (contrat socle 1.26) : livreurs libres ou bientôt libres près du
 * point de ramassage, livreurs sur le chemin retour, sans nom ni position ; réservée au module des formules Pro.
 *
 * Le monde : Boutique Test ramasse à Cocody. Koffi et Awa sont livreurs ; Awa rentre par le Plateau puis Yopougon.
 */
class LiveAvailabilityTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'UTC'));
        $this->company->update(['timezone' => 'UTC', 'slug' => 'rapide', 'directory_listed' => true]);
        $this->cocody->update(['place_code' => 'abidjan-cocody']);
        $this->yopougon->update(['place_code' => 'abidjan-yopougon']);
        $this->plateau->update(['place_code' => 'abidjan-plateau']);
        foreach ([$this->courierA, $this->courierB] as $courier) {
            $courier->forceFill(['is_available' => true, 'last_seen_at' => now()])->save();
        }
        $this->courierB->update(['return_zone_ids' => [$this->plateau->id, $this->yopougon->id]]);
        [, $this->key] = ApiKey::issue($this->merchant, 'Jibiat Marchand', ['orders:read', 'orders:write'], $this->merchantUser);
    }

    private function api(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->json($method, '/api/public/v1/'.$uri, $data, ['Authorization' => 'Bearer '.$this->key]);
    }

    private function availability(string $query = ''): array
    {
        $response = $this->api('GET', 'availability'.$query)->assertOk();
        $this->assertSame([], Contract::validate('availability-response', $response->json()));

        return $response->json('data');
    }

    /** Livraison de départ d'Awa à Angré (Cocody) : faite ou encore en cours */
    private function departure(bool $done): Order
    {
        $order = $this->createOrder(['delivery_zone_id' => $this->angre->id]);
        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        $mission = app(OrderDispatcher::class)->assign($this->admin, $order, AssignmentType::Delivery, $this->courierB);
        if ($done) {
            $mission->forceFill(['status' => AssignmentStatus::Completed, 'completed_at' => now()->subMinutes(10)])->save();
            $order->forceFill(['status' => OrderStatus::Delivered])->save();
        }

        return $order->fresh();
    }

    public function test_a_company_without_the_pro_module_shares_nothing(): void
    {
        $this->courierA->zones()->sync([$this->cocody->id => ['is_backup' => false]]);
        $essentiel = Plan::create(['name' => 'Essentiel', 'price_monthly' => 25000, 'features' => [PlatformFeature::Automation->value, PlatformFeature::Api->value]]);
        $this->company->forceFill(['plan_id' => $essentiel->id])->save();

        $this->assertSame(LiveAvailability::none(), $this->availability());

        $pro = Plan::create(['name' => 'Pro', 'price_monthly' => 60000, 'features' => PlatformFeature::values()]);
        $this->company->forceFill(['plan_id' => $pro->id])->save();
        $this->assertContains(PlatformFeature::LiveAvailability->value, PlatformFeature::values());
        $this->travel(1)->minutes();
        $this->assertTrue($this->availability()['live']);
    }

    public function test_free_couriers_near_the_pickup_are_counted_without_their_names(): void
    {
        // Personne près de Cocody : Koffi et Awa sont en service mais sans zone ni position
        $none = $this->availability();
        $this->assertSame('busy', $none['level']);
        $this->assertSame(0, $none['couriers_free']);

        // Koffi travaille habituellement à Cocody ; Awa est à 1 km de la boutique (position récente)
        $this->courierA->zones()->sync([$this->cocody->id => ['is_backup' => false]]);
        $this->merchant->update(['pickup_lat' => 5.3600, 'pickup_lng' => -3.9900]);
        $this->courierB->forceFill(['current_lat' => 5.3690, 'current_lng' => -3.9900, 'last_location_at' => now()])->save();
        $this->travel(1)->minutes();

        $data = $this->availability();
        $this->assertSame('available', $data['level']);
        $this->assertSame(2, $data['couriers_free']);
        $this->assertSame('Cocody', $data['pickup_zone']);
        $this->assertStringStartsWith('2 livreurs libres près de chez vous', $data['message']);
        $json = json_encode($data);
        $this->assertStringNotContainsString('Koffi', $json);
        $this->assertStringNotContainsString('Awa', $json);
        $this->assertStringNotContainsString('5.369', $json);

        // Awa s'éloigne (position récente à 10 km) : seul Koffi reste
        $this->courierB->forceFill(['current_lat' => 5.4500])->save();
        $this->travel(1)->minutes();
        $this->assertSame(1, $this->availability()['couriers_free']);

        // Plus personne en service
        $this->courierA->update(['is_available' => false]);
        $this->courierB->update(['is_available' => false]);
        $this->travel(1)->minutes();
        $closed = $this->availability();
        $this->assertSame('closed', $closed['level']);
        $this->assertSame('Aucun livreur en service en ce moment.', $closed['message']);
    }

    public function test_a_courier_on_his_return_path_is_shown_for_his_destination(): void
    {
        $this->company->update(['return_trips' => Company::AUTO_ON]);
        $this->courierA->update(['is_available' => false]);
        $this->departure(done: true);
        $this->departure(done: false);

        // Awa finit à Cocody (une livraison restante) puis rentre par le Plateau et Yopougon
        $data = $this->availability('?delivery_place=abidjan-yopougon');
        $this->assertSame('return_trip', $data['level']);
        $this->assertSame([['ends_in' => 'Cocody', 'heads_to' => ['Plateau', 'Yopougon'], 'in_progress' => true, 'covers_delivery' => true]], $data['return_trips']);
        $this->assertSame('Un livreur finit sa tournée à Cocody et rentre vers Plateau et Yopougon : livraison possible aujourd\'hui.', $data['message']);

        // Sans destination : on ne sait pas si elle est sur son chemin
        $this->assertNull($this->availability()['return_trips'][0]['covers_delivery']);

        // Vers Cocody : pas sur son chemin ; il finit ses courses tout près, donc bientôt libre
        $data = $this->availability('?delivery_place=abidjan-cocody');
        $this->assertFalse($data['return_trips'][0]['covers_delivery']);
        $this->assertSame('soon', $data['level']);

        // Trois livraisons restantes : il n'est pas encore en phase retour, il le sera plus tard
        $this->departure(done: false);
        $this->departure(done: false);
        $this->travel(1)->minutes();
        $later = $this->availability('?delivery_place=abidjan-yopougon');
        $this->assertFalse($later['return_trips'][0]['in_progress']);
        $this->assertSame('busy', $later['level']);

        // Chemin retour coupé chez l'entreprise : plus rien
        $this->company->update(['return_trips' => Company::AUTO_OFF]);
        $this->travel(1)->minutes();
        $this->assertSame([], $this->availability('?delivery_place=abidjan-yopougon')['return_trips']);
    }

    public function test_the_quote_and_the_directory_carry_the_availability(): void
    {
        $this->courierA->zones()->sync([$this->cocody->id => ['is_backup' => false]]);

        $quote = $this->api('POST', 'quotes', ['pickup_place' => 'abidjan-cocody-angre', 'delivery_place' => 'abidjan-yopougon'])->assertOk();
        $this->assertSame([], Contract::validate('quote', $quote->json()));
        $quote->assertJsonPath('data.total', 1500)->assertJsonPath('data.availability.level', 'available');

        // Point de départ où l'entreprise ne ramasse pas
        $this->api('GET', 'availability?pickup_place=abidjan-marcory')->assertStatus(422)->assertJsonValidationErrors('pickup_place');

        $quotes = $this->postJson('/api/public/directory/quotes', ['pickup_place' => 'abidjan-cocody-angre', 'delivery_place' => 'abidjan-yopougon'])->assertOk();
        $this->assertSame([], Contract::validate('directory-quotes', $quotes->json()));
        $quotes->assertJsonPath('data.0.availability.couriers_free', 1);
        // Sans point de départ : pas de disponibilité
        $this->postJson('/api/public/directory/quotes', ['delivery_place' => 'abidjan-yopougon'])->assertOk()->assertJsonMissingPath('data.0.availability');

        $listed = $this->getJson('/api/public/directory/availability?pickup_place=abidjan-cocody-angre&delivery_place=abidjan-yopougon')->assertOk();
        $this->assertSame([], Contract::validate('directory-availability', $listed->json()));
        $listed->assertJsonPath('data.0.slug', 'rapide')->assertJsonPath('data.0.availability.level', 'available');
        $this->getJson('/api/public/directory/availability?pickup_place=abidjan-marcory')->assertOk()->assertJsonCount(0, 'data');

        // Hors formule Pro : absente de la liste, « live » faux dans le devis
        $essentiel = Plan::create(['name' => 'Essentiel', 'price_monthly' => 25000, 'features' => []]);
        $this->company->forceFill(['plan_id' => $essentiel->id])->save();
        $this->getJson('/api/public/directory/availability?pickup_place=abidjan-cocody-angre')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_merchant_is_told_when_the_availability_changes(): void
    {
        WebhookSubscription::create([
            'company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'url' => 'https://awa.jibiat-marchand.com/hook',
            'events' => ['availability.changed'], 'secret' => 'whsec_live', 'is_active' => true,
        ]);
        config(['services.webhooks.allow_private_targets' => true]);
        Http::fake(['awa.jibiat-marchand.com/*' => Http::response('ok')]);
        $live = app(LiveAvailability::class);

        // Premier passage : le niveau est retenu, rien n'a encore changé
        $this->assertSame(0, $live->notifyChanges());
        $this->travel(1)->minutes();
        $this->assertSame(0, $live->notifyChanges());

        // Koffi se libère à Cocody : « occupé » devient « disponible »
        $this->courierA->zones()->sync([$this->cocody->id => ['is_backup' => false]]);
        $this->travel(1)->minutes();
        $this->assertSame(1, $live->notifyChanges());
        $this->travel(1)->minutes();
        $this->assertSame(0, $live->notifyChanges());

        $sent = Http::recorded(fn (Request $r) => str_contains($r->url(), 'awa.jibiat-marchand.com/hook'))
            ->map(fn (array $pair) => json_decode($pair[0]->body(), true))->values();
        $this->assertCount(1, $sent);
        $this->assertSame([], Contract::validate('availability-webhook', $sent[0]));
        $this->assertSame('availability.changed', $sent[0]['event']);
        $this->assertSame('abidjan-cocody', $sent[0]['data']['pickup_place']);
        $this->assertSame('available', $sent[0]['data']['availability']['level']);
    }
}

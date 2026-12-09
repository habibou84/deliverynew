<?php

namespace Tests\Feature\Api;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Enums\VehicleType;
use App\Models\Company;
use App\Models\Courier;
use App\Models\CourierRule;
use App\Models\Order;
use App\Models\Plan;
use App\Services\Assignment\AutoAssigner;
use App\Services\Assignment\PlanningDigest;
use App\Services\Assignment\ReturnTrips;
use App\Services\Orders\OrderDispatcher;
use App\Services\Orders\OrderWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Chemin retour : un livreur en fin de tournée récupère, là où il termine, les colis qu'il peut livrer le jour même
 * sur ses communes retour, puis les livre. Phase retour (livraisons de départ restantes), tri des colis (les autres
 * suivent le ramassage habituel), minimum et maximum de colis, priorité sur le planning, essai, formule.
 *
 * Le monde : Boutique Test à Cocody. Awa livre à Cocody et rentre par le Plateau puis Yopougon.
 */
class ReturnTripTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->rule($this->grid, $this->cocody, $this->plateau, 1500);
        // Lundi 15 h
        $this->travelTo(CarbonImmutable::parse('2026-11-23 15:00', 'UTC'));
        $this->company->update(['timezone' => 'UTC', 'return_trips' => Company::AUTO_ON]);
        foreach ([$this->courierA, $this->courierB] as $courier) {
            $courier->forceFill(['is_available' => true, 'last_seen_at' => now(), 'vehicle_type' => VehicleType::Moto])->save();
        }
        $this->courierB->zones()->sync([$this->cocody->id => ['is_backup' => false]]);
        $this->courierB->update(['return_zone_ids' => [$this->plateau->id, $this->yopougon->id]]);
    }

    /** Livraison de départ d'Awa à Cocody : faite ou encore en cours */
    private function departure(bool $done, ?Courier $courier = null): Order
    {
        $order = $this->createOrder(['delivery_zone_id' => $this->angre->id]);
        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        $mission = app(OrderDispatcher::class)->assign($this->admin, $order, AssignmentType::Delivery, $courier ?? $this->courierB);
        if ($done) {
            $mission->forceFill(['status' => AssignmentStatus::Completed, 'completed_at' => now()->subMinutes(10)])->save();
            $order->forceFill(['status' => OrderStatus::Delivered])->save();
        }

        return $order->fresh();
    }

    /** Colis validé qui attend chez Boutique Test (Cocody) */
    private function waiting(int $zoneId, array $attributes = []): Order
    {
        $order = $this->createOrder(['delivery_zone_id' => $zoneId]);
        $order->forceFill(['status' => OrderStatus::Confirmed, 'confirmed_at' => now(), ...$attributes])->save();

        return $order->fresh();
    }

    private function picker(Order $order): ?int
    {
        return $order->fresh()->activeAssignment(AssignmentType::Pickup)?->courier_id;
    }

    private function pass(): int
    {
        return count(app(ReturnTrips::class)->run($this->company->fresh()));
    }

    public function test_at_the_end_of_the_round_the_courier_takes_only_the_parcels_of_the_return_path_and_delivers_them(): void
    {
        $this->departure(done: true);
        $this->departure(done: false);
        $yopougon = $this->waiting($this->yopougon->id);
        $plateau = $this->waiting($this->plateau->id);
        $cocody = $this->waiting($this->cocody->id);

        $this->assertSame(2, $this->pass());
        $this->assertSame([$this->courierB->id, $this->courierB->id, null], [$this->picker($yopougon), $this->picker($plateau), $this->picker($cocody)]);
        $mission = $plateau->fresh()->activeAssignment(AssignmentType::Pickup);
        $this->assertSame([AssignmentStatus::Accepted, 'return'], [$mission->status, $mission->source]);
        $this->assertSame(
            'Ramassage confié automatiquement à Awa Livreuse, sur son chemin retour (il termine à Cocody, il livre à Plateau en rentrant).',
            $plateau->events()->where('type', 'note')->latest('id')->first()->note,
        );

        // Rien de plus au passage suivant
        $this->assertSame(0, $this->pass());

        // Colis récupéré : la livraison lui est confiée dans la foulée, même sans livraison automatique
        app(OrderWorkflow::class)->transition($this->courierB->user, $plateau->fresh(), OrderStatus::PickedUp);
        $delivery = $plateau->fresh()->activeAssignment(AssignmentType::Delivery);
        $this->assertSame([$this->courierB->id, 'return'], [$delivery?->courier_id, $delivery?->source]);
        $this->assertStringContainsString('sur son chemin retour, il a déjà le colis', $plateau->events()->where('type', 'note')->latest('id')->first()->note);
    }

    public function test_the_return_starts_only_near_the_end_of_the_round(): void
    {
        $a = $this->waiting($this->yopougon->id);
        $this->waiting($this->plateau->id);

        // Pas encore parti : aucune livraison faite aujourd'hui
        $this->departure(done: false);
        $this->assertSame(0, $this->pass());

        // Encore 3 livraisons de départ : trop tôt (seuil à 2)
        $this->departure(done: true);
        $this->departure(done: false);
        $this->departure(done: false);
        $this->assertSame(0, $this->pass());

        // Seuil à 3 : le retour commence
        $this->company->update(['return_trips_remaining' => 3]);
        $this->assertSame(2, $this->pass());
        $this->assertSame($this->courierB->id, $this->picker($a));
    }

    public function test_the_pickup_must_be_where_he_ends_and_the_courier_in_service(): void
    {
        $this->departure(done: true);
        $order = $this->waiting($this->plateau->id);
        $this->company->update(['return_trips_min_parcels' => 1]);

        // Il termine à Yopougon, la boutique est à Cocody
        $far = $this->departure(done: false);
        $far->forceFill(['delivery_zone_id' => $this->yopougon->id])->save();
        $this->assertSame(0, $this->pass());
        $far->forceFill(['delivery_zone_id' => $this->angre->id])->save();

        // Hors service, fin de service passée, sans communes retour
        $this->courierB->update(['is_available' => false]);
        $this->assertSame(0, $this->pass());
        $this->courierB->update(['is_available' => true, 'shift_ends_at' => '14:00']);
        $this->assertSame(0, $this->pass());
        $this->courierB->update(['shift_ends_at' => null, 'return_zone_ids' => null]);
        $this->assertSame(0, $this->pass());

        $this->courierB->update(['return_zone_ids' => [$this->plateau->id]]);
        $this->assertSame(1, $this->pass());
        $this->assertSame($this->courierB->id, $this->picker($order));
    }

    public function test_only_parcels_that_can_be_delivered_today_are_taken(): void
    {
        $this->departure(done: true);
        $this->company->update(['return_trips_min_parcels' => 1, 'auto_delivery_max_cod' => 50000]);

        $tomorrow = $this->waiting($this->plateau->id, ['delivery_scheduled_date' => '2026-11-24']);
        $badPhone = $this->waiting($this->plateau->id, ['recipient_phone' => '123']);
        $tooMuch = $this->waiting($this->plateau->id, ['cod_amount' => 80000]);
        $this->assertSame(0, $this->pass());

        // Après l'heure limite : plus rien ne part aujourd'hui
        $ok = $this->waiting($this->plateau->id);
        $this->company->update(['daily_cutoff_time' => '14:00']);
        $this->assertSame(0, $this->pass());
        $this->company->update(['daily_cutoff_time' => null]);
        $this->assertSame(1, $this->pass());
        $this->assertSame([null, null, null, $this->courierB->id], [$this->picker($tomorrow), $this->picker($badPhone), $this->picker($tooMuch), $this->picker($ok)]);
    }

    public function test_minimum_and_maximum_of_parcels(): void
    {
        $this->departure(done: true);
        $first = $this->waiting($this->plateau->id);

        // Un seul colis : pas de déplacement (minimum 2)
        $this->assertSame(0, $this->pass());

        // Maximum 2 colis retour par livreur : d'abord ceux de la première commune du trajet
        $this->company->update(['return_trips_max_parcels' => 2]);
        $yopougon = $this->waiting($this->yopougon->id);
        $second = $this->waiting($this->plateau->id);
        $this->assertSame(2, $this->pass());
        $this->assertSame([$this->courierB->id, $this->courierB->id, null], [$this->picker($first), $this->picker($second), $this->picker($yopougon)]);
        $this->assertSame(0, $this->pass());

        // Capacité du livreur : colis en cours au plus
        $this->company->update(['return_trips_max_parcels' => null]);
        $this->courierB->update(['max_parcels' => 2]);
        $this->assertSame(0, $this->pass());
        $this->courierB->update(['max_parcels' => 3]);
        $this->assertSame(1, $this->pass());
    }

    public function test_the_return_path_comes_before_the_planning_but_not_before_the_team(): void
    {
        $this->departure(done: true);
        $this->company->update(['auto_pickup' => Company::AUTO_ON, 'return_trips_min_parcels' => 1]);
        CourierRule::create(['company_id' => $this->company->id, 'type' => 'pickup', 'courier_id' => $this->courierA->id, 'zone_ids' => [$this->cocody->id]]);

        // À la validation : Awa, sur place et qui livrera en rentrant, passe avant Koffi du planning
        $order = $this->createOrder(['delivery_zone_id' => $this->plateau->id]);
        $order->forceFill(['status' => OrderStatus::Pending])->save();
        app(OrderWorkflow::class)->transition($this->dispatcher, $order, OrderStatus::Confirmed);
        $this->assertSame($this->courierB->id, $this->picker($order));

        // Hors chemin retour : le planning, comme avant
        $other = $this->createOrder(['delivery_zone_id' => $this->cocody->id]);
        $other->forceFill(['status' => OrderStatus::Pending])->save();
        app(OrderWorkflow::class)->transition($this->dispatcher, $other, OrderStatus::Confirmed);
        $this->assertSame($this->courierA->id, $this->picker($other));

        // Ramassage du planning pas encore commencé : repris par le livreur du chemin retour
        $planned = $this->waiting($this->yopougon->id);
        app(OrderDispatcher::class)->assign($this->admin, $planned, AssignmentType::Pickup, $this->courierA, AutoAssigner::SOURCE_PLANNING);
        // Ramassage confié à la main par l'équipe, ou déjà en route : on n'y touche pas
        $manual = $this->waiting($this->yopougon->id);
        app(OrderDispatcher::class)->assign($this->admin, $manual, AssignmentType::Pickup, $this->courierA);
        $started = $this->waiting($this->yopougon->id);
        app(OrderDispatcher::class)->assign($this->admin, $started, AssignmentType::Pickup, $this->courierA, AutoAssigner::SOURCE_PLANNING)
            ->forceFill(['status' => AssignmentStatus::InProgress])->save();

        $this->artisan('assignments:auto')->assertSuccessful();
        $this->assertSame([$this->courierB->id, $this->courierA->id, $this->courierA->id], [$this->picker($planned), $this->picker($manual), $this->picker($started)]);
    }

    public function test_trial_notes_the_choice_and_the_feature_is_part_of_automation(): void
    {
        $this->departure(done: true);
        $this->company->update(['return_trips' => Company::AUTO_TRIAL, 'return_trips_min_parcels' => 1]);
        $order = $this->waiting($this->plateau->id);

        $this->assertSame(0, $this->pass());
        $this->assertSame(0, $this->pass());
        $this->assertNull($this->picker($order));
        $this->assertStringContainsString(
            'Essai du chemin retour : le ramassage et la livraison auraient été confiés à Awa Livreuse, sur son chemin retour',
            $order->events()->where('type', 'note')->sole()->note,
        );

        // Automatisation suspendue, ou formule sans l'assignation automatique : rien
        $this->company->forceFill(['return_trips' => Company::AUTO_ON, 'automation_paused_at' => now()])->save();
        $this->assertSame(0, $this->pass());
        $without = Plan::create(['name' => 'Sans', 'price_monthly' => 1000, 'features' => []]);
        $with = Plan::create(['name' => 'Avec', 'price_monthly' => 2000, 'features' => [PlatformFeature::Automation->value]]);
        $this->company->forceFill(['automation_paused_at' => null, 'plan_id' => $without->id])->save();
        $this->assertSame(0, $this->pass());
        $this->company->forceFill(['plan_id' => $with->id])->save();
        $this->assertSame(1, $this->pass());
    }

    public function test_the_team_and_the_courier_see_the_return_trip(): void
    {
        $this->departure(done: true);
        $this->company->update(['return_trips_min_parcels' => 1]);
        $plateau = $this->waiting($this->plateau->id);
        $cocody = $this->waiting($this->cocody->id);

        // Livreurs libres : Awa est sur le retour, un des deux colis de la boutique est sur son chemin
        Sanctum::actingAs($this->dispatcher);
        $row = collect($this->getJson('/api/v1/couriers/availability')->assertOk()->json('data'))->firstWhere('id', $this->courierB->id);
        $this->assertSame(['Plateau', 'Yopougon'], $row['return_zones']);
        $this->assertSame(['ends_in' => ['Cocody'], 'parcels' => 0], $row['return_phase']);
        $this->assertSame([2, 1], [$row['nearby']['count'], $row['nearby']['on_return_path']]);
        $orders = collect($this->getJson("/api/v1/couriers/{$this->courierB->id}/availability")->assertOk()->json('data.stops.0.orders'))->pluck('on_return_path', 'id');
        $this->assertSame([true, false], [$orders[$plateau->id], $orders[$cocody->id]]);
        // Koffi n'a pas de communes retour
        $other = collect($this->getJson('/api/v1/couriers/availability')->json('data'))->firstWhere('id', $this->courierA->id);
        $this->assertSame([[], null], [$other['return_zones'], $other['return_phase']]);

        // Une fois confié : la liste des courses le signale
        $this->assertSame(1, $this->pass());
        $list = collect($this->getJson('/api/v1/orders?per_page=50')->assertOk()->json('data'))->pluck('return_trip', 'id');
        $this->assertSame([true, false], [$list[$plateau->id], $list[$cocody->id]]);

        // Le livreur voit sa mission avec sa source
        Sanctum::actingAs($this->courierB->user);
        $mission = collect($this->getJson('/api/v1/courier/missions')->assertOk()->json('data'))->firstWhere('order.id', $plateau->id);
        $this->assertSame(['pickup', 'return'], [$mission['type'], $mission['source']]);
    }

    public function test_statistics_count_the_return_deliveries_and_the_morning_message_recalls_the_path(): void
    {
        $this->departure(done: true);
        $this->company->update(['return_trips_min_parcels' => 1]);
        $order = $this->waiting($this->plateau->id);
        $this->assertSame(1, $this->pass());
        $workflow = app(OrderWorkflow::class);
        $workflow->transition($this->courierB->user, $order->fresh(), OrderStatus::PickedUp);
        $workflow->transition($this->courierB->user, $order->fresh(), OrderStatus::OutForDelivery);
        $workflow->transition($this->courierB->user, $order->fresh(), OrderStatus::Delivered, ['collected_amount' => (int) $order->fresh()->cod_amount]);
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/couriers?from=2026-11-23&to=2026-11-23')->assertOk()->json('data');
        $awa = collect($data['couriers'])->firstWhere('id', $this->courierB->id);
        $this->assertSame([1, 1], [$awa['return_delivered'], $data['totals']['return_delivered']]);
        $this->assertSame(0, collect($data['couriers'])->firstWhere('id', $this->courierA->id)['return_delivered']);
        $this->assertStringContainsString('1 colis** livré sur le chemin retour des livreurs, dont 1 par Awa Livreuse', collect($data['highlights'])->pluck('text')->join(' | '));

        // Message du matin : ses communes retour, dans l'ordre
        $lines = collect(app(PlanningDigest::class)->linesFor($this->company->id, '2026-11-24'))->keyBy(fn ($e) => $e['user']->id);
        $this->assertSame(['Chemin retour : Plateau → Yopougon (colis à récupérer en fin de tournée et à livrer en rentrant)'], $lines[$this->courierB->user_id]['lines']);
        $this->assertFalse($lines->has($this->courierA->user_id));
        // Chemin retour à l'arrêt : pas de rappel
        $this->company->update(['return_trips' => Company::AUTO_OFF]);
        $this->assertSame([], app(PlanningDigest::class)->linesFor($this->company->id, '2026-11-24'));
    }
}

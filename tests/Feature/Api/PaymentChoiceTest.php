<?php

namespace Tests\Feature\Api;

use App\Enums\WhatsAppTemplate;
use App\Models\Order;
use App\Models\OutboundMessage;
use App\Models\Plan;
use App\Models\WhatsAppAccount;
use App\Services\Messaging\WhatsAppConnection;
use App\Services\Orders\PaymentChoices;
use App\Services\Platform\DeliveryBilling;
use App\Services\WhatsApp\Conversation;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Confirmation du client le matin : annonce de la livraison du jour, choix du paiement, affichage chez le livreur.
 */
class PaymentChoiceTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private const RECIPIENT = '+2250707070707';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Carbon::setTestNow('2026-11-23 09:00:00');
        $this->company->update(['payment_ask' => true, 'payment_ask_time' => '08:00']);
    }

    /** Course validée, à livrer aujourd'hui */
    private function order(array $data = []): Order
    {
        $order = $this->createOrder($data);
        Sanctum::actingAs($this->dispatcher);
        if ($order->fresh()->status->value === 'pending') {
            $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'confirmed'])->assertOk();
        }

        return $order->fresh();
    }

    /** @return list<string> réponses envoyées au client */
    private function say(string $text): array
    {
        $lastId = (int) OutboundMessage::max('id');
        app(Conversation::class)->handle($this->company->fresh(), self::RECIPIENT, 'text', $text);

        return OutboundMessage::where('id', '>', $lastId)->orderBy('id')->pluck('body')->all();
    }

    private function asks()
    {
        return OutboundMessage::where('template_name', WhatsAppTemplate::DeliveryToday->value)->orderBy('id')->get();
    }

    public function test_client_is_told_in_the_morning_and_chooses_how_to_pay(): void
    {
        $order = $this->order(['items_amount' => 12000]);

        // Avant l'heure : rien
        Carbon::setTestNow('2026-11-23 07:30:00');
        $this->artisan('orders:payment-choice')->assertSuccessful();
        $this->assertCount(0, $this->asks());

        Carbon::setTestNow('2026-11-23 08:05:00');
        $this->artisan('orders:payment-choice')->assertSuccessful();
        $this->artisan('orders:payment-choice')->assertSuccessful();
        $ask = $this->asks()->sole();
        $this->assertSame(self::RECIPIENT, $ask->to);
        $this->assertSame($order->id, $ask->order_id);
        $this->assertStringContainsString('livré aujourd\'hui par '.$this->company->name, $ask->body);
        $this->assertStringContainsString('seulement après avoir vu le colis', $ask->body);
        $this->assertNotNull($order->fresh()->payment_choice_asked_at);

        // Le bouton « Mobile money » arrive comme un message portant ce texte
        $replies = $this->say('Mobile money');
        $this->assertCount(1, $replies);
        $this->assertStringContainsString('mobile money', $replies[0]);
        $this->assertSame(PaymentChoices::MOBILE_MONEY, $order->fresh()->payment_choice);

        // Il change d'avis ; un autre message n'est pas une réponse
        $this->assertStringContainsString('montant exact', $this->say('finalement en espèces')[0]);
        $this->assertSame(PaymentChoices::CASH, $order->fresh()->payment_choice);

        // Le livreur et le dispatch le voient sur la course
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.payment_choice.choice', 'cash')
            ->assertJsonPath('data.payment_choice.label', 'Espèces');
    }

    public function test_one_message_per_client_and_only_for_parcels_to_pay_today(): void
    {
        $a = $this->order(['items_amount' => 5000]);
        $b = $this->order(['items_amount' => 7000]);
        $paid = $this->order(['recipient_phone' => '0708080808', 'items_amount' => 0, 'fee_payer' => 'merchant']);
        $tomorrow = $this->order(['recipient_phone' => '0709090909', 'delivery_scheduled_date' => '2026-11-24']);

        $this->assertSame(1, app(PaymentChoices::class)->tick());
        $ask = $this->asks()->sole();
        $this->assertStringContainsString(Money::format((int) ($a->cod_amount + $b->cod_amount)), $ask->body);
        $this->assertNull($paid->fresh()->payment_choice_asked_at);
        $this->assertNull($tomorrow->fresh()->payment_choice_asked_at);

        // « 2 » juste après la question vaut « Espèces », pour ses deux colis
        $this->say('2');
        $this->assertSame('cash', $a->fresh()->payment_choice);
        $this->assertSame('cash', $b->fresh()->payment_choice);

        // La fois suivante, sans réponse, le livreur voit son habitude
        Carbon::setTestNow('2026-11-25 09:00:00');
        $next = $this->order();
        app(PaymentChoices::class)->tick();
        $this->getJson("/api/v1/orders/{$next->id}")->assertOk()
            ->assertJsonPath('data.payment_choice.choice', null)
            ->assertJsonPath('data.payment_choice.usual', 'cash');
    }

    public function test_it_is_part_of_pro_and_switched_from_automatic_messages(): void
    {
        $this->order();
        Sanctum::actingAs($this->admin);
        $row = fn () => collect($this->getJson('/api/v1/whatsapp/messages')->json('data.messages'))->firstWhere('id', 'payment_choice');

        $this->assertTrue($row()['on']);
        $this->assertStringContainsString('Heure : 08:00', $row()['link']['label']);
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['payment_ask_time' => '07:30'])->assertOk()->assertJsonPath('data.payment_ask_time', '07:30');

        // Formule sans le module : le message ne part pas et ne s'allume pas
        $this->company->forceFill(['plan_id' => Plan::create(['name' => 'Sans', 'price_monthly' => 1000, 'features' => []])->id])->save();
        Sanctum::actingAs($this->admin->fresh());
        $this->assertFalse($row()['on']);
        $this->assertTrue($row()['locked']);
        $this->putJson('/api/v1/whatsapp/messages/payment_choice', ['on' => true])->assertForbidden();
        $this->assertSame(0, app(PaymentChoices::class)->tick());
        $this->assertCount(0, $this->asks());

        // À la course livrée, le Pro le comprend
        app(DeliveryBilling::class)->switch($this->company->fresh(), DeliveryBilling::DELIVERY);
        Sanctum::actingAs($this->admin->fresh());
        $this->assertSame(1, app(PaymentChoices::class)->tick());

        // Coupé dans les messages automatiques
        $this->putJson('/api/v1/whatsapp/messages/payment_choice', ['on' => false])->assertOk()->assertJsonPath('data.on', false);
        $this->assertFalse($this->company->fresh()->payment_ask);
    }

    public function test_the_template_is_submitted_to_meta_with_its_buttons(): void
    {
        config(['messaging.whatsapp.driver' => 'auto']);
        Http::fake(['*/987/message_templates' => Http::response(['id' => 't1', 'status' => 'PENDING'])]);
        $account = WhatsAppAccount::create([
            'company_id' => $this->company->id, 'owner_type' => 'company', 'provider' => 'meta_cloud',
            'phone_number_id' => '1234', 'waba_id' => '987', 'access_token' => 'tok', 'status' => 'connected',
        ]);

        $this->assertSame('ok', app(WhatsAppConnection::class)->submitTemplates($account)['livraison_du_jour']);

        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])->first(fn ($r) => ($r['name'] ?? null) === 'livraison_du_jour');
        $this->assertSame('BODY', $sent['components'][0]['type']);
        $this->assertSame([['type' => 'QUICK_REPLY', 'text' => 'Mobile money'], ['type' => 'QUICK_REPLY', 'text' => 'Espèces']], $sent['components'][1]['buttons']);
        // Les autres modèles restent sans boutons
        $other = collect(Http::recorded())->map(fn ($pair) => $pair[0])->first(fn ($r) => ($r['name'] ?? null) === 'colis_en_route');
        $this->assertCount(1, $other['components']);
    }
}

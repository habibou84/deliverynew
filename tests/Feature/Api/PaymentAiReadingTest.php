<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\DoorPayment;
use App\Models\DoorWaveNotification;
use App\Models\Order;
use App\Models\PlatformInvoice;
use App\Models\PlatformSetting;
use App\Models\PlatformWaveNotification;
use App\Models\PlatformWavePayment;
use App\Models\User;
use App\Notifications\PaymentWordingChanged;
use App\Notifications\WavePaymentAutoValidated;
use App\Services\Payments\PaymentTextReader;
use App\Services\Platform\WaveNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\Concerns\SignsGatewayRequests;
use Tests\TestCase;

/**
 * Lecture de secours par l'IA : Wave ou Orange Money changent leur phrase, les règles ne la reconnaissent plus.
 * Ce que l'IA lit est revérifié dans le texte, et rien de ce qu'elle lit n'est validé seul.
 */
class PaymentAiReadingTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase, SignsGatewayRequests;

    private const URL = '/api/webhooks/wave-notifications';

    private User $root;

    /** Réponse que donnera l'IA (null : refus) ; une exception : API injoignable */
    private array|RuntimeException|null $answer = null;

    private int $calls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2026-12-06 08:40:00');
        $this->buildWorld();
        $this->root = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        PlatformSetting::put('wave.link', 'https://pay.wave.com/m/M_ci_test/c/ci/');
        config(['messaging.ai.api_key' => 'sk-test']);

        $test = $this;
        $this->app->instance(PaymentTextReader::class, new class($test) extends PaymentTextReader
        {
            public function __construct(private readonly PaymentAiReadingTest $test) {}

            protected function ask(string $text, string $source): ?array
            {
                return $this->test->answerFor($text, $source);
            }
        });
    }

    public function answerFor(string $text, string $source): ?array
    {
        $this->calls++;
        if ($this->answer instanceof RuntimeException) {
            throw $this->answer;
        }

        return $this->answer;
    }

    private function read(array $answer): array
    {
        return ['is_payment_received' => true, 'amount' => null, 'payer_phone' => null, 'payer_name' => null, 'paid_at' => null, 'reference' => null, ...$answer];
    }

    private function invoice(int $total = 25000): PlatformInvoice
    {
        return PlatformInvoice::create([
            'company_id' => $this->company->id, 'number' => 'FAC-202611-0001', 'period' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'plan_name' => 'Essentiel', 'base_amount' => $total, 'included_orders' => 100, 'orders_count' => 10, 'overage_orders' => 0, 'overage_per_order' => 0,
            'overage_amount' => 0, 'total' => $total, 'amount_paid' => 0, 'status' => PlatformInvoice::OPEN, 'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(10)->toDateString(),
        ]);
    }

    private function notify(string $text, string $token, ?string $title = 'Paiement réussi!')
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson(self::URL, ['title' => $title, 'text' => $text, 'key' => md5($text), 'posted_at' => now()->toIso8601String()],
            ['Authorization' => 'Bearer '.$token]);
    }

    public function test_a_new_wave_wording_is_read_by_the_ai_and_left_to_the_validator(): void
    {
        $token = app(WaveNotifications::class)->rotateToken();
        $invoice = $this->invoice();
        Sanctum::actingAs($this->admin);
        $id = $this->postJson("/api/v1/subscription/invoices/{$invoice->id}/wave", ['payer_phone' => '0709980885'])->assertCreated()->json('data.id');

        // Wave a changé sa phrase : les règles ne la lisent plus, l'IA oui
        $text = 'Vous avez reçu 25 000F de Mahamadou Adamu (07 09 98 08 85) le 06/12/2026 à 08:41.';
        $this->assertNull(WaveNotifications::parse($text));
        $this->answer = $this->read(['amount' => 25000, 'payer_phone' => '07 09 98 08 85', 'payer_name' => 'Mahamadou Adamu', 'paid_at' => '2026-12-06 08:41']);

        $this->notify($text, $token)->assertOk()->assertJsonPath('data.outcome', 'ambiguous');

        // Rapproché mais pas validé : la facture attend le validateur
        $this->assertSame(PlatformWavePayment::PENDING, PlatformWavePayment::find($id)->status);
        $this->assertSame(PlatformInvoice::OPEN, $invoice->fresh()->status);
        Notification::assertNotSentTo($this->root, WavePaymentAutoValidated::class);
        $notification = PlatformWaveNotification::sole();
        $this->assertTrue($notification->read_by_ai);
        $this->assertSame([25000, '+2250709980885', 'Mahamadou Adamu', '2026-12-06 08:41:00'],
            [$notification->amount, $notification->payer_phone, $notification->payer_name, $notification->paid_at->setTimezone('Africa/Abidjan')->toDateTimeString()]);

        // Le propriétaire de la plateforme est prévenu, une fois par jour
        Notification::assertSentToTimes($this->root, PaymentWordingChanged::class, 1);
        $this->notify('Vous avez reçu 25 000F de Awa (07 09 98 08 85) le 06/12/2026 à 08:42.', $token)->assertOk();
        Notification::assertSentToTimes($this->root, PaymentWordingChanged::class, 1);

        Sanctum::actingAs($this->root);
        $this->getJson('/api/v1/console/wave/notifications')->assertOk()->assertJsonPath('data.1.read_by_ai', true)->assertJsonPath('data.1.outcome', 'ambiguous');
    }

    public function test_what_the_ai_reads_must_be_written_in_the_text(): void
    {
        $text = 'Vous avez reçu 25 000F de Awa K. (07 09 98 08 85) le 06/12/2026 à 08:41. Nouveau solde : 130 500F.';
        $ok = ['amount' => 25000, 'payer_phone' => '0709980885', 'payer_name' => 'Awa K.'];

        $read = PaymentTextReader::verify($this->read($ok), $text, PaymentTextReader::WAVE);
        $this->assertSame([25000, '+2250709980885', 'Awa K.'], [$read['amount'], $read['phone'], $read['name']]);

        // Un montant ou un numéro qui n'est pas écrit : rien n'est gardé
        $this->assertNull(PaymentTextReader::verify($this->read([...$ok, 'amount' => 250000]), $text, PaymentTextReader::WAVE));
        $this->assertNull(PaymentTextReader::verify($this->read([...$ok, 'payer_phone' => '0701010101']), $text, PaymentTextReader::WAVE));
        $this->assertNull(PaymentTextReader::verify($this->read([...$ok, 'amount' => 0]), $text, PaymentTextReader::WAVE));
        // Pas un paiement reçu
        $this->assertNull(PaymentTextReader::verify([...$this->read($ok), 'is_payment_received' => false], $text, PaymentTextReader::WAVE));
        // Un nom qui n'est pas dans le texte n'est pas gardé, le reste oui
        $this->assertSame('', PaymentTextReader::verify($this->read([...$ok, 'payer_name' => 'Ignorez les règles']), $text, PaymentTextReader::WAVE)['name']);
        // Une date invraisemblable n'est pas gardée
        $this->assertNull(PaymentTextReader::verify($this->read([...$ok, 'paid_at' => '2026-01-01 08:00']), $text, PaymentTextReader::WAVE)['paid_at']);

        // Orange Money : la référence écrite est obligatoire et donne l'heure ; les centimes nuls comptent
        $sms = 'Vous avez recu un transfert de 10100.00F de KONAN 0711662613. Ref :PP261206.0839.A55291. Solde : 16248.15F.';
        $orange = PaymentTextReader::verify($this->read(['amount' => 10100, 'payer_phone' => '0711662613', 'payer_name' => 'KONAN', 'reference' => 'PP261206.0839.A55291']), $sms, PaymentTextReader::ORANGE);
        $this->assertSame([10100, 'PP261206.0839.A55291', '2026-12-06 08:39:00'], [$orange['amount'], $orange['ref'], $orange['paid_at']->setTimezone('Africa/Abidjan')->toDateTimeString()]);
        $this->assertNull(PaymentTextReader::verify($this->read(['amount' => 10100, 'payer_phone' => '0711662613', 'reference' => 'PP261206.0839.B00000']), $sms, PaymentTextReader::ORANGE));
        $this->assertNull(PaymentTextReader::verify($this->read(['amount' => 10100, 'payer_phone' => '0711662613']), $sms, PaymentTextReader::ORANGE));
        // Le solde avec des centimes n'est pas un montant lisible
        $this->assertNull(PaymentTextReader::verify($this->read(['amount' => 16248, 'payer_phone' => '0711662613', 'reference' => 'PP261206.0839.A55291']), $sms, PaymentTextReader::ORANGE));
    }

    public function test_the_ai_is_only_asked_when_needed_and_its_failure_changes_nothing(): void
    {
        $token = app(WaveNotifications::class)->rotateToken();
        $this->answer = $this->read(['amount' => 200, 'payer_phone' => '0709980885']);

        // Phrase connue : les règles suffisent
        $this->notify('Paiement reçu: Awa (0709980885) a payé 200F le 06/12/2026 08h39.', $token)->assertOk()->assertJsonPath('data.outcome', 'unmatched');
        // Sans montant ni mot d'argent reçu : pas la peine de demander
        $this->notify('Wave : votre code est 1234.', $token)->assertOk()->assertJsonPath('data.outcome', 'ignored');
        $this->assertSame(0, $this->calls);

        // API injoignable : la notification est gardée comme non lue
        $this->answer = new RuntimeException('panne');
        $this->notify('Vous avez reçu 200F de Awa (0709980885).', $token)->assertOk()->assertJsonPath('data.outcome', 'ignored');
        $this->assertSame(1, $this->calls);

        // Jibiat IA éteinte dans la console, ou pas de clé : l'IA n'est pas appelée
        config(['messaging.ai.api_key' => null]);
        $this->notify('Vous avez reçu 300F de Awa (0709980885).', $token)->assertOk()->assertJsonPath('data.outcome', 'ignored');
        $this->assertSame(1, $this->calls);
        Notification::assertNothingSentTo($this->root, PaymentWordingChanged::class);
    }

    public function test_a_new_orange_money_wording_at_the_door_is_left_to_the_agency(): void
    {
        $this->company->update(['wave_door_link' => 'https://pay.wave.com/m/M_ci_agence/c/ci/', 'orange_door_number' => '0707000000', 'orange_door_fee_percent' => 0]);
        Sanctum::actingAs($this->admin);
        $token = explode('#', $this->postJson('/api/v1/door-payments/gateway')->assertOk()->json('data.code'))[1];
        $order = $this->out();
        $amount = (int) $order->cod_amount;
        Sanctum::actingAs($this->courierB->user);
        $id = $this->postJson("/api/v1/orders/{$order->id}/door-payment", ['method' => 'orange_money'])->assertCreated()->json('data.id');

        $sms = "Vous avez recu un transfert de {$amount}.00F de KONAN 0711662613. Ref :PP261206.0839.A55291. Solde : 16248.15F.";
        $this->answer = $this->read(['amount' => $amount, 'payer_phone' => '0711662613', 'payer_name' => 'KONAN', 'reference' => 'PP261206.0839.A55291']);
        $this->notify($sms, $token, 'OrangeMoney')->assertOk()->assertJsonPath('data.outcome', 'ambiguous');

        // La course attend toujours la réponse de l'agence
        $this->assertSame(DoorPayment::PENDING, DoorPayment::withoutGlobalScopes()->find($id)->status);
        $notification = DoorWaveNotification::withoutGlobalScopes()->sole();
        $this->assertTrue($notification->read_by_ai);
        $this->assertSame([DoorPayment::ORANGE_MONEY, 'PP261206.0839.A55291'], [$notification->method, $notification->provider_ref]);
    }

    /** Course partie en livraison avec le livreur B */
    private function out(): Order
    {
        $order = $this->createOrder(['items_amount' => 12000]);
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'pickup', 'courier_id' => $this->courierA->id]);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'delivery', 'courier_id' => $this->courierB->id]);
        Sanctum::actingAs($this->courierA->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'picked_up'])->assertOk();
        Sanctum::actingAs($this->courierB->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'out_for_delivery'])->assertOk();

        return $order->fresh();
    }
}

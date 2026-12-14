<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Jobs\AlertWaveValidator;
use App\Models\PlatformInvoice;
use App\Models\PlatformSetting;
use App\Models\PlatformWaveNotification;
use App\Models\PlatformWavePayment;
use App\Models\User;
use App\Notifications\GatewayPhoneAlert;
use App\Notifications\WavePaymentAutoValidated;
use App\Notifications\WavePaymentDecided;
use App\Notifications\WavePaymentReceived;
use App\Notifications\WavePaymentToValidate;
use App\Services\Payments\GatewayDevice;
use App\Services\Payments\GatewayHealth;
use App\Services\Platform\WaveNotifications;
use App\Services\Platform\WavePayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\Concerns\SignsGatewayRequests;
use Tests\TestCase;

/**
 * Validation automatique des paiements Wave : le téléphone du compte marchand transmet la notification de
 * Wave Business, le paiement annoncé du même numéro et du même montant est enregistré sur la facture.
 */
class WaveNotificationTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase, SignsGatewayRequests;

    private const URL = '/api/webhooks/wave-notifications';

    private User $root;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->buildWorld();
        $this->root = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        PlatformSetting::put('wave.link', 'https://pay.wave.com/m/M_ci_test/c/ci/');
        $this->token = app(WaveNotifications::class)->rotateToken();
    }

    private function invoice(string $number, int $total = 25000): PlatformInvoice
    {
        return PlatformInvoice::create([
            'company_id' => $this->company->id, 'number' => $number, 'period' => '2026-10', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'plan_name' => 'Essentiel', 'base_amount' => $total, 'included_orders' => 100, 'orders_count' => 10, 'overage_orders' => 0, 'overage_per_order' => 0,
            'overage_amount' => 0, 'total' => $total, 'amount_paid' => 0, 'status' => PlatformInvoice::OPEN, 'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(10)->toDateString(),
        ]);
    }

    private function announce(PlatformInvoice $invoice, string $phone = '0709980885'): int
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson("/api/v1/subscription/invoices/{$invoice->id}/wave", ['payer_phone' => $phone])->assertCreated()->json('data.id');
    }

    private function notify(string $text, array $more = [], ?string $token = null)
    {
        // Le téléphone n'a pas de session : seulement son jeton
        $this->app['auth']->forgetGuards();

        return $this->postJson(self::URL, ['title' => 'Paiement réussi!', 'text' => $text, 'key' => '0|com.wave.business|12', 'posted_at' => now()->toIso8601String(), ...$more],
            ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }

    /** Texte de Wave Business ; $paidAt : heure du paiement écrite par Wave (maintenant par défaut) */
    private static function text(string $amount = '25 000F', string $phone = '0709980885', ?Carbon $paidAt = null): string
    {
        $when = ($paidAt ?? now())->copy()->setTimezone('Africa/Abidjan')->format('d/m/Y H\\hi');

        return "Paiement À DISTANCE reçu: Mahamadou Adamu ({$phone}) a payé {$amount} le {$when}.";
    }

    public function test_the_wave_notification_validates_the_announced_payment(): void
    {
        $invoice = $this->invoice('FAC-202610-0001');
        $id = $this->announce($invoice);

        $this->notify(self::text())->assertOk()->assertJsonPath('data.outcome', 'matched');

        $invoice->refresh();
        $this->assertSame([PlatformInvoice::PAID, 25000], [$invoice->status, $invoice->amount_paid]);
        $payment = $invoice->payments()->sole();
        $this->assertNull($payment->recorded_by);
        $this->assertStringContainsString('notification de Wave Business', $payment->notes);
        $this->assertSame(PlatformWavePayment::RECEIVED, PlatformWavePayment::find($id)->status);
        Notification::assertSentTo($this->root, WavePaymentAutoValidated::class);

        // Le téléphone renvoie la même notification (réseau coupé) : comptée une seule fois
        $this->notify(self::text())->assertOk()->assertJsonPath('data.outcome', 'matched');
        $this->assertSame(1, PlatformWaveNotification::count());
        $this->assertSame(1, $invoice->payments()->count());

        // Console : la notification et sa facture, le téléphone vu
        Sanctum::actingAs($this->root);
        $this->getJson('/api/v1/console/wave/notifications')->assertOk()->assertJsonPath('data.0.outcome', 'matched')->assertJsonPath('data.0.invoice.number', 'FAC-202610-0001')
            ->assertJsonPath('data.0.payer_phone', '07 09 98 08 85')->assertJsonPath('data.0.payer_name', 'Mahamadou Adamu');
        $this->getJson('/api/v1/console/wave')->assertJsonPath('data.gateway.linked', true)->assertJsonPath('data.gateway.seen_at', fn ($v) => $v !== null);
    }

    public function test_the_validator_is_only_told_when_a_declared_payment_is_still_waiting_a_minute_later(): void
    {
        Queue::fake();
        $invoice = $this->invoice('FAC-202610-0001');
        $id = $this->announce($invoice);
        // Annoncé : personne n'est dérangé, le téléphone validera
        Notification::assertNothingSent();

        // « J'ai payé » : l'écran passe en vérification, le validateur sera prévenu dans une minute si rien n'arrive
        $this->postJson("/api/v1/subscription/wave-payments/{$id}/paid")->assertOk()->assertJsonPath('data.claimed_at', fn ($v) => $v !== null);
        Notification::assertNothingSent();
        Queue::assertPushed(AlertWaveValidator::class, fn (AlertWaveValidator $job) => $job->paymentId === $id && $job->delay !== null);

        // Une minute plus tard, toujours rien : une alerte, une seule
        app(WavePayments::class)->alertIfStillPending($id);
        app(WavePayments::class)->alertIfStillPending($id);
        Notification::assertSentToTimes($this->root, WavePaymentReceived::class, 1);

        // Validé entre-temps par la notification de Wave : pas d'alerte, et l'entreprise est prévenue par sa cloche
        $second = $this->invoice('FAC-202610-0002', 6000);
        $other = $this->announce($second);
        $this->postJson("/api/v1/subscription/wave-payments/{$other}/paid")->assertOk();
        $this->notify(self::text('6 000F'), ['key' => 'k2'])->assertOk()->assertJsonPath('data.outcome', 'matched');
        app(WavePayments::class)->alertIfStillPending($other);
        Notification::assertSentToTimes($this->root, WavePaymentReceived::class, 1);
        Notification::assertSentTo($this->admin, WavePaymentDecided::class, fn (WavePaymentDecided $n) => $n->payment->id === $other && str_starts_with($n->toArray($this->admin)['title'], 'Paiement confirmé'));
    }

    public function test_the_validator_is_reminded_until_the_declared_payment_is_decided(): void
    {
        Queue::fake();
        PlatformSetting::put('wave.validator_email', 'paiements@jibiat.com');
        PlatformSetting::put('wave.validator_phone', '+2250507016739');
        $payments = app(WavePayments::class);
        $id = $this->announce($this->invoice('FAC-202610-0001'));
        $this->postJson("/api/v1/subscription/wave-payments/{$id}/paid")->assertOk();

        // Une minute : première alerte ; pas encore de relance
        $this->travel(1)->minutes();
        $payments->alertIfStillPending($id);
        $this->assertSame(0, $payments->remindDue());

        // Trois minutes : relance 1, une seule fois, par e-mail et SMS, avec la cloche
        $this->travel(2)->minutes();
        $this->assertSame(1, $payments->remindDue());
        $this->assertSame(0, $payments->remindDue());
        $alerts = PlatformWavePayment::find($id)->alerts;
        $this->assertSame([1, 'mail+journal'], [$alerts[1]['reminder'], $alerts[1]['channel']]);
        Notification::assertSentOnDemand(WavePaymentToValidate::class, fn (WavePaymentToValidate $n, $c, AnonymousNotifiable $to) => str_starts_with($n->toMail($to)->subject, 'Rappel 1 : paiement Wave toujours à valider, depuis 3 min'));
        Notification::assertSentTo($this->root, WavePaymentReceived::class, fn (WavePaymentReceived $n) => $n->reminder === 1 && $n->toArray($this->root)['severity'] === 'alert');

        // Serveur arrêté sept minutes : seule la dernière relance due part (la 3e), sans SMS
        $this->travel(7)->minutes();
        $this->assertSame(1, $payments->remindDue());
        $alerts = PlatformWavePayment::find($id)->alerts;
        $this->assertSame([3, 'mail'], [$alerts[2]['reminder'], $alerts[2]['channel']]);

        // Décidé : plus aucune relance
        Sanctum::actingAs($this->root);
        $this->postJson("/api/v1/console/wave/payments/{$id}/decide", ['decision' => 'missing'])->assertOk();
        $this->travel(10)->minutes();
        $this->assertSame(0, $payments->remindDue());
    }

    public function test_a_first_alert_lost_with_its_job_is_caught_up_and_reminders_stop_after_an_hour(): void
    {
        Queue::fake();
        $payments = app(WavePayments::class);
        $id = $this->announce($this->invoice('FAC-202610-0001'));
        $this->postJson("/api/v1/subscription/wave-payments/{$id}/paid")->assertOk();

        $this->travel(90)->seconds();
        $this->assertSame(0, $payments->remindDue());
        $this->travel(40)->seconds();
        $this->assertSame(1, $payments->remindDue());
        $this->assertSame(0, PlatformWavePayment::find($id)->alerts[0]['reminder']);

        $this->travel(58)->minutes();
        $this->assertSame(1, $payments->remindDue());
        $this->assertSame(10, PlatformWavePayment::find($id)->alerts[1]['reminder']);
        $this->travel(30)->minutes();
        $this->assertSame(0, $payments->remindDue());
    }

    public function test_the_phone_gives_signs_of_life_and_the_validator_is_told_when_it_goes_wrong(): void
    {
        PlatformSetting::put('wave.validator_email', 'paiements@jibiat.com');
        $health = app(GatewayHealth::class);
        $beat = fn (array $data) => $this->notify('', ['heartbeat' => true, ...$data])->assertOk()->assertJsonPath('data.outcome', 'heartbeat');

        // Ancienne application (aucun signe de vie) : pas surveillée
        $this->notify(self::text())->assertOk();
        $this->travel(3)->hours();
        $this->assertSame(0, $health->watch());

        $beat(['battery' => 80, 'charging' => true, 'listener' => true, 'sms' => false, 'version' => '2.0']);
        Sanctum::actingAs($this->root);
        $this->getJson('/api/v1/console/wave')->assertJsonPath('data.gateway.health.monitored', true)->assertJsonPath('data.gateway.health.battery', 80)
            ->assertJsonPath('data.gateway.health.problems', []);
        $this->assertSame(0, $health->watch());

        // Débranché, batterie faible : une alerte (e-mail du validateur et cloche), pas deux
        $beat(['battery' => 12, 'charging' => false, 'listener' => true]);
        $this->assertSame(1, $health->watch());
        $this->assertSame(0, $health->watch());
        Notification::assertSentOnDemand(GatewayPhoneAlert::class, fn (GatewayPhoneAlert $n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'paiements@jibiat.com'
            && str_contains($n->toMail($to)->render(), 'Batterie à 12 %'));
        Notification::assertSentTo($this->root, GatewayPhoneAlert::class, fn (GatewayPhoneAlert $n) => $n->toArray($this->root)['href'] === '/console/paiements');

        // Plus de nouvelles : nouveau problème, signalé tout de suite ; rappel une heure plus tard
        $this->travel(GatewayHealth::SILENT_MINUTES + 1)->minutes();
        $this->assertSame(1, $health->watch());
        Sanctum::actingAs($this->root);
        $this->getJson('/api/v1/console/wave')->assertJsonPath('data.gateway.health.problems.0.code', 'silent');
        $this->travel(30)->minutes();
        $this->assertSame(0, $health->watch());
        $this->travel(31)->minutes();
        $this->assertSame(1, $health->watch());

        // De retour : message, puis plus rien
        $beat(['battery' => 60, 'charging' => true, 'listener' => true]);
        $this->assertSame(1, $health->watch());
        $this->assertSame(0, $health->watch());
        Notification::assertSentTo($this->root, GatewayPhoneAlert::class, fn (GatewayPhoneAlert $n) => str_contains($n->toArray($this->root)['title'], 'de nouveau en ligne'));

        // Sans jeton : refusé ; téléphone délié : plus surveillé
        $this->notify('', ['heartbeat' => true], 'faux')->assertUnauthorized();
        Sanctum::actingAs($this->root);
        $this->deleteJson('/api/v1/console/wave/gateway')->assertOk()->assertJsonPath('data.gateway.health.monitored', false);
    }

    public function test_the_payment_phone_rings_for_a_declared_payment_and_can_answer(): void
    {
        Queue::fake();
        $beat = fn () => $this->gatewayPost($this->token, ['heartbeat' => true, 'battery' => 80, 'charging' => true, 'listener' => true])->assertOk();
        $decide = fn (string $what, ?string $pin) => $this->gatewayPost($this->token, ['decide' => $what, 'decision' => 'received', 'pin' => $pin]);
        $invoice = $this->invoice('FAC-202610-0001');
        $id = $this->announce($invoice);
        $this->postJson("/api/v1/subscription/wave-payments/{$id}/paid")->assertOk();

        // Pas encore alerté : le téléphone ne sonne pas
        $beat()->assertJsonPath('data.alarms', []);
        $this->travel(1)->minutes();
        app(WavePayments::class)->alertIfStillPending($id);
        $beat()->assertJsonCount(1, 'data.alarms')->assertJsonPath('data.alarms.0.id', "p{$id}")->assertJsonPath('data.alarms.0.amount', '25 000 F')
            ->assertJsonPath('data.alarms.0.line', fn (string $line) => str_contains($line, 'FAC-202610-0001'));

        // « Reçu » sur le téléphone : la facture est payée, la sonnerie s'arrête
        $beat()->assertJsonPath('data.pin_set', false);
        $decide("p{$id}", '4821')->assertStatus(409)->assertJsonPath('code', 'pin_missing');
        $this->gatewayPost($this->token, ['set_pin' => '4821'])->assertOk()->assertJsonPath('data.outcome', 'pin_set');
        $beat()->assertJsonPath('data.pin_set', true);
        $decide("p{$id}", null)->assertForbidden();
        $decide("p{$id}", '0000')->assertForbidden()->assertJsonPath('code', 'pin_wrong');
        $this->assertSame(PlatformInvoice::OPEN, $invoice->fresh()->status);
        $decide("d{$id}", '4821')->assertNotFound();
        $decide("p{$id}", '4821')->assertOk()->assertJsonPath('data.status', 'received');
        $this->assertSame(PlatformInvoice::PAID, $invoice->fresh()->status);
        $this->assertStringContainsString('téléphone des paiements', $invoice->payments()->sole()->notes);
        $beat()->assertJsonPath('data.alarms', []);
    }

    public function test_the_link_code_alone_is_not_enough_once_the_phone_has_signed(): void
    {
        Queue::fake();
        $invoice = $this->invoice('FAC-202610-0001');
        $id = $this->announce($invoice);

        // Le téléphone relié signe son premier envoi : sa clé est retenue, la console le montre
        $this->gatewayPost($this->token, ['test' => true])->assertOk();
        Sanctum::actingAs($this->root);
        $this->getJson('/api/v1/console/wave')->assertJsonPath('data.gateway.health.protected', true)->assertJsonPath('data.gateway.health.pin_set', false);

        // Code de liaison volé : sans la clé du téléphone, ni annonce de paiement ni signe de vie
        $this->notify(self::text())->assertUnauthorized();
        $this->gatewayPost($this->token, ['text' => self::text(), 'key' => 'k1'], 'voleur')->assertUnauthorized();
        $this->assertSame(PlatformWavePayment::PENDING, PlatformWavePayment::find($id)->status);

        // Envoi rejoué ou modifié en route, horloge décalée (le serveur donne son heure)
        $this->gatewayPost($this->token, ['heartbeat' => true], 'phone', -3600)->assertStatus(409)->assertJsonPath('server_time', now()->getTimestamp());
        $this->app['auth']->forgetGuards();
        $this->postJson(self::URL, ['text' => self::text()], ['Authorization' => 'Bearer '.$this->token, 'X-Passerelle-Time' => (string) now()->getTimestamp(),
            'X-Passerelle-Key' => 'AAAA', 'X-Passerelle-Signature' => 'AAAA'])->assertUnauthorized();

        // Le vrai téléphone, lui, valide toujours
        $this->gatewayPost($this->token, ['text' => self::text(), 'key' => 'k2'])->assertOk()->assertJsonPath('data.outcome', 'matched');
        $this->assertSame(PlatformInvoice::PAID, $invoice->fresh()->status);

        // Code du téléphone : le changer demande l'ancien ; cinq codes faux bloquent la réponse
        $this->gatewayPost($this->token, ['set_pin' => '12'])->assertStatus(422);
        $this->gatewayPost($this->token, ['set_pin' => '4821'])->assertOk();
        $this->gatewayPost($this->token, ['set_pin' => '1111'])->assertForbidden();
        $this->gatewayPost($this->token, ['set_pin' => '1111', 'old_pin' => '4821'])->assertOk();
        foreach (range(1, GatewayDevice::PIN_ATTEMPTS) as $try) {
            $this->gatewayPost($this->token, ['decide' => 'p1', 'decision' => 'received', 'pin' => '9999'])->assertForbidden();
        }
        $this->gatewayPost($this->token, ['decide' => 'p1', 'decision' => 'received', 'pin' => '1111'])->assertStatus(429)->assertJsonPath('code', 'pin_locked');

        // Autre téléphone relié : nouvelle clé, nouveau code à choisir, l'ancien téléphone n'est plus écouté
        Sanctum::actingAs($this->root);
        $code = $this->postJson('/api/v1/console/wave/gateway', ['current_password' => 'password'])->assertOk()
            ->assertJsonPath('data.gateway.health.protected', false)->json('data.gateway_code');
        $token = explode('#', $code)[1];
        $this->gatewayPost($this->token, ['heartbeat' => true])->assertUnauthorized();
        $this->gatewayPost($token, ['heartbeat' => true], 'nouveau')->assertOk()->assertJsonPath('data.pin_set', false);
    }

    public function test_an_old_app_is_still_heard_but_cannot_answer_from_the_phone(): void
    {
        // Ancienne application : pas de signature. Elle transmet encore, mais ne répond plus « Reçu » depuis le téléphone
        $this->notify('', ['heartbeat' => true])->assertOk();
        $this->notify('', ['decide' => 'p1', 'decision' => 'received'])->assertStatus(426)->assertJsonPath('code', 'outdated');
        $this->notify('', ['set_pin' => '4821'])->assertStatus(426);
        Sanctum::actingAs($this->root);
        $this->getJson('/api/v1/console/wave')->assertJsonPath('data.gateway.health.protected', false);
    }

    public function test_a_purchase_can_be_cancelled_until_the_payment_is_declared_paid(): void
    {
        Queue::fake();
        $pack = fn (string $number) => tap($this->invoice($number, 2500), fn (PlatformInvoice $i) => $i->forceFill(['kind' => PlatformInvoice::PRO_PACK, 'purchase' => ['quantity' => 100]])->save());

        // Annoncé puis abandonné : l'achat s'annule et le paiement n'attend plus rien
        $abandoned = $pack('FAC-202610-0001');
        $id = $this->announce($abandoned);
        $this->deleteJson("/api/v1/subscription/purchases/{$abandoned->id}")->assertOk();
        $this->assertSame(PlatformInvoice::VOID, $abandoned->fresh()->status);
        $this->assertSame(PlatformWavePayment::MISSING, PlatformWavePayment::find($id)->status);
        // Sa notification arrivée après coup ne valide rien
        $this->notify(self::text('2 500F'))->assertOk()->assertJsonPath('data.outcome', 'unmatched');

        // Déclaré payé : en vérification, plus d'annulation
        $paid = $pack('FAC-202610-0002');
        $id = $this->announce($paid);
        $this->postJson("/api/v1/subscription/wave-payments/{$id}/paid")->assertOk();
        $this->deleteJson("/api/v1/subscription/purchases/{$paid->id}")->assertJsonValidationErrors(['invoice' => 'Votre paiement est en vérification']);
        $this->assertSame(PlatformInvoice::OPEN, $paid->fresh()->status);
    }

    public function test_nothing_is_validated_when_the_number_or_the_amount_differs(): void
    {
        $invoice = $this->invoice('FAC-202610-0001');
        $this->announce($invoice);

        $this->notify(self::text(phone: '0101010101'))->assertOk()->assertJsonPath('data.outcome', 'unmatched');
        $this->notify(self::text('20 000F'))->assertOk()->assertJsonPath('data.outcome', 'unmatched');
        // Autre notification de Wave Business : gardée pour le diagnostic, sans effet
        $this->notify('Votre solde est de 25 000F.')->assertOk()->assertJsonPath('data.outcome', 'ignored');

        $this->assertSame(PlatformInvoice::OPEN, $invoice->fresh()->status);
        Notification::assertNotSentTo($this->root, WavePaymentAutoValidated::class);
    }

    public function test_a_payment_made_before_the_announcement_or_long_after_it_is_left_to_the_validator(): void
    {
        $invoice = $this->invoice('FAC-202610-0001');
        $id = $this->announce($invoice);

        // Payé une heure avant l'annonce (heure écrite par Wave), même si le téléphone ne le transmet que maintenant
        $this->notify(self::text(paidAt: now()->subHour()))->assertJsonPath('data.outcome', 'unmatched');
        // Texte sans heure : l'heure d'arrivée sur le téléphone sert de repère
        $this->notify('Paiement reçu: Mahamadou Adamu (0709980885) a payé 25 000F.', ['posted_at' => now()->subHour()->toIso8601String()])->assertJsonPath('data.outcome', 'unmatched');
        // Annonce de plus de 48 heures
        PlatformWavePayment::query()->whereKey($id)->update(['created_at' => now()->subHours(50)]);
        $this->notify(self::text(), ['key' => 'autre'])->assertJsonPath('data.outcome', 'unmatched');

        $this->assertSame(PlatformInvoice::OPEN, $invoice->fresh()->status);
    }

    public function test_the_same_invoice_announced_twice_is_paid_once_and_two_invoices_are_left_to_the_validator(): void
    {
        $invoice = $this->invoice('FAC-202610-0001');
        $first = $this->announce($invoice);
        $second = $this->announce($invoice);

        $this->notify(self::text())->assertJsonPath('data.outcome', 'matched');
        $this->assertSame([PlatformInvoice::PAID, 25000], [$invoice->fresh()->status, $invoice->fresh()->amount_paid]);
        $this->assertSame([PlatformWavePayment::MISSING, PlatformWavePayment::RECEIVED], [PlatformWavePayment::find($first)->status, PlatformWavePayment::find($second)->status]);

        // Deux factures du même montant annoncées depuis le même numéro : rien n'est validé
        $a = $this->invoice('FAC-202611-0001');
        $b = $this->invoice('FAC-202612-0001');
        $this->announce($a);
        $this->announce($b);
        $this->notify(self::text(), ['key' => 'suivante'])->assertJsonPath('data.outcome', 'ambiguous');
        $this->assertSame([PlatformInvoice::OPEN, PlatformInvoice::OPEN], [$a->fresh()->status, $b->fresh()->status]);
    }

    public function test_the_phone_needs_the_token_created_in_the_console(): void
    {
        $invoice = $this->invoice('FAC-202610-0001');
        $this->announce($invoice);

        $this->notify(self::text(), token: 'faux')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->postJson(self::URL, ['text' => self::text()])->assertUnauthorized();
        $this->assertSame(PlatformInvoice::OPEN, $invoice->fresh()->status);

        // Relier un téléphone : mot de passe demandé, code montré une fois, l'ancien jeton ne marche plus
        Sanctum::actingAs($this->root);
        $this->postJson('/api/v1/console/wave/gateway', ['current_password' => 'non'])->assertJsonValidationErrors('current_password');
        $code = $this->postJson('/api/v1/console/wave/gateway', ['current_password' => 'password'])->assertOk()->assertJsonPath('data.gateway.linked', true)->json('data.gateway_code');
        [$url, $token] = explode('#', $code);
        $this->assertStringEndsWith(self::URL, $url);
        $this->assertStringNotContainsString($token, (string) PlatformSetting::get('wave.gateway_token'));
        $this->getJson('/api/v1/console/wave')->assertJsonMissingPath('data.gateway_code');

        $this->notify(self::text())->assertUnauthorized();
        // Bouton « Essayer » de l'application : le téléphone est vu, rien n'est enregistré
        $this->notify('', ['test' => true], $token)->assertOk()->assertJsonPath('data.outcome', 'test');
        $this->assertSame(0, PlatformWaveNotification::count());
        $this->notify(self::text(), token: $token)->assertOk()->assertJsonPath('data.outcome', 'matched');

        // Délier : plus rien n'est accepté ; le Comptable ne relie pas de téléphone, une entreprise ne lit pas les notifications
        Sanctum::actingAs($this->root);
        $this->deleteJson('/api/v1/console/wave/gateway')->assertOk()->assertJsonPath('data.gateway.linked', false);
        $this->notify(self::text(), ['key' => 'après'], $token)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->withRole(Role::PlatformAccountant)->create(['company_id' => null]));
        $this->postJson('/api/v1/console/wave/gateway', ['current_password' => 'password'])->assertForbidden();
        $this->getJson('/api/v1/console/wave/notifications')->assertOk();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/console/wave/notifications')->assertForbidden();
    }

    public function test_a_notification_delivered_late_is_dated_by_wave_and_the_company_screen_follows(): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 23:50:00'));
        $invoice = $this->invoice('FAC-202610-0001');
        $id = $this->announce($invoice);
        $this->getJson('/api/v1/subscription/wave-payments')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.status', 'pending');

        // Payé à 23h55 ; le téléphone, sans réseau, ne transmet que le lendemain matin
        $paidAt = Carbon::parse('2026-12-06 23:55:00');
        $this->travelTo(Carbon::parse('2026-12-07 07:30:00'));
        $this->notify(self::text(paidAt: $paidAt), ['posted_at' => now()->toIso8601String()])->assertOk()->assertJsonPath('data.outcome', 'matched');

        // Le paiement est daté du jour où Wave l'a reçu
        $this->assertSame('2026-12-06', $invoice->payments()->sole()->paid_on->toDateString());
        $this->assertSame('2026-12-06 23:55:00', PlatformWaveNotification::sole()->paid_at->toDateTimeString());

        // L'écran de l'entreprise relit cet état pour se mettre à jour seul ; une autre entreprise ne le voit pas
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/subscription/wave-payments')->assertOk()->assertJsonPath('data.0.status', 'received')->assertJsonPath('data.0.invoice_id', $invoice->id);
        Sanctum::actingAs($this->root);
        $this->getJson('/api/v1/subscription/wave-payments')->assertNotFound();
        $this->getJson('/api/v1/console/wave/notifications')->assertJsonPath('data.0.paid_at', fn ($v) => str_starts_with((string) $v, '2026-12-06T23:55'));
    }

    public function test_reading_the_wave_business_text(): void
    {
        $read = WaveNotifications::parse('Paiement À DISTANCE reçu: Mahamadou Adamu (0709980885) a payé 200F le 06/12/2026 08h45.');
        $this->assertSame(['Mahamadou Adamu', '+2250709980885', 200, '2026-12-06 08:45:00'], [$read['name'], $read['phone'], $read['amount'], $read['paid_at']->toDateTimeString()]);
        // Date sans heure, ou pas de date : le reste est lu quand même
        $this->assertSame('2026-12-06 00:00:00', WaveNotifications::parse('Paiement reçu: Awa (0709980885) a payé 200F le 06/12/2026.')['paid_at']->toDateTimeString());
        $this->assertNull(WaveNotifications::parse('Paiement reçu: Awa (0709980885) a payé 200F.')['paid_at']);
        $this->assertNull(WaveNotifications::parse('Paiement reçu: Awa (0709980885) a payé 200F le 31/02/2026 08h45.')['paid_at']);
        // Montants avec séparateurs (espace insécable, point), paiement sur place
        $this->assertSame(25000, WaveNotifications::parse("Paiement reçu: Awa K. (07 09 98 08 85) a payé 25\u{202F}000F le 06/12/2026 08h45.")['amount']);
        $this->assertSame(1250000, WaveNotifications::parse('Paiement reçu: Awa (+2250709980885) a payé 1.250.000 FCFA le 06/12/2026.')['amount']);
        $this->assertNull(WaveNotifications::parse('Vous avez envoyé 200F à Mahamadou Adamu (0709980885).'));
        $this->assertNull(WaveNotifications::parse('Paiement reçu: Awa (12) a payé 200F.'));
    }
}

<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\PlatformAuditLog;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Connect\DirectConnect;
use App\Services\Platform\MarchandLink;
use App\Services\Premium\PremiumCards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Console › Réglages › Liaison avec Jibiat Marchand : secrets partagés et adresses réglés par le Propriétaire, gardés
 * chiffrés, jamais renvoyés ; sans valeur dans la console, celle du fichier .env sert.
 */
class MarchandLinkTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private const URL = '/api/v1/console/marchand-link';

    private const SECRET = 'secret-de-la-console-0123456789abcdef';

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.jibiat_marchand.premium_secret' => null,
            'connect.clients.jibiat-marchand.secret' => null,
        ]);
        $this->buildWorld();
        $this->company->update(['slug' => 'rapide']);
        $this->root = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
    }

    private function link(): MarchandLink
    {
        return app(MarchandLink::class);
    }

    public function test_nothing_set_shows_server_values(): void
    {
        Sanctum::actingAs($this->root);
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.premium_secret.ready', false)
            ->assertJsonPath('data.connect_secret.ready', false)
            ->assertJsonPath('data.url.value', 'https://jibiat-marchand.com')
            ->assertJsonPath('data.url.source', 'env')
            ->assertJsonPath('data.api_url.value', 'https://api.jibiat-marchand.com')
            ->assertJsonPath('data.redirect_hosts.value', 'jibiat-marchand.com, *.jibiat-marchand.com');
        $this->assertFalse(PremiumCards::configured());
        $this->assertSame('', DirectConnect::secret());
    }

    public function test_owner_sets_secrets_kept_encrypted_and_never_returned(): void
    {
        Sanctum::actingAs($this->root);
        $response = $this->putJson(self::URL, ['premium_secret' => self::SECRET, 'connect_secret' => self::SECRET.'-connexion'])->assertOk()
            ->assertJsonPath('data.premium_secret.ready', true)
            ->assertJsonPath('data.premium_secret.source', 'console')
            ->assertJsonPath('data.premium_secret.fingerprint', MarchandLink::fingerprint(self::SECRET))
            ->assertJsonPath('data.connect_secret.source', 'console');
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}-[0-9A-F]{4}$/', $response->json('data.premium_secret.fingerprint'));

        // Utilisés par les cartes Premium et la connexion directe
        $this->assertSame(self::SECRET, $this->link()->premiumSecret());
        $this->assertTrue(PremiumCards::configured());
        $this->assertSame(self::SECRET.'-connexion', DirectConnect::secret());

        // Chiffrés en base, absents du journal
        $this->assertStringNotContainsString(self::SECRET, (string) PlatformSetting::get('marchand_link.premium_secret'));
        $log = PlatformAuditLog::query()->where('action', 'console.marchand-link.update')->sole();
        $this->assertSame('••••', $log->data['input']['premium_secret']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($log->data));

        // Un champ vide ne change rien
        $this->putJson(self::URL, ['premium_secret' => '', 'url' => null])->assertOk()->assertJsonPath('data.premium_secret.source', 'console');
        $this->assertSame(self::SECRET, $this->link()->premiumSecret());
    }

    public function test_console_value_wins_over_server_and_reset_returns_to_it(): void
    {
        config(['services.jibiat_marchand.premium_secret' => 'secret-du-fichier-env']);
        Sanctum::actingAs($this->root);
        $this->getJson(self::URL)->assertJsonPath('data.premium_secret.source', 'env')
            ->assertJsonPath('data.premium_secret.fingerprint', MarchandLink::fingerprint('secret-du-fichier-env'));

        $this->putJson(self::URL, ['premium_secret' => self::SECRET])->assertOk()->assertJsonPath('data.premium_secret.source', 'console');
        $this->assertSame(self::SECRET, $this->link()->premiumSecret());

        $this->deleteJson(self::URL.'/premium_secret')->assertOk()->assertJsonPath('data.premium_secret.source', 'env');
        $this->assertSame('secret-du-fichier-env', $this->link()->premiumSecret());
        $this->deleteJson(self::URL.'/autre')->assertNotFound();
    }

    public function test_secret_unreadable_after_a_server_key_change_falls_back(): void
    {
        PlatformSetting::put('marchand_link.connect_secret', 'chiffre-avec-une-autre-cle');
        Sanctum::actingAs($this->root);
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.connect_secret.ready', false)
            ->assertJsonPath('data.connect_secret.unreadable', true);
        $this->assertSame('', DirectConnect::secret());
    }

    public function test_weak_secrets_and_bad_addresses_are_refused(): void
    {
        Sanctum::actingAs($this->root);
        $this->putJson(self::URL, ['premium_secret' => 'trop-court'])->assertJsonValidationErrors('premium_secret');
        $this->putJson(self::URL, ['connect_secret' => str_repeat('a', 20).' '.str_repeat('b', 20)])->assertJsonValidationErrors('connect_secret');
        foreach (['http://jibiat-marchand.com', 'https://jibiat-marchand.com/chemin', 'https://utilisateur@jibiat-marchand.com', 'https://localhost', 'jibiat-marchand.com'] as $bad) {
            $this->putJson(self::URL, ['api_url' => $bad])->assertJsonValidationErrors('api_url');
        }
        foreach (['*', '*.com', 'https://jibiat-marchand.com', 'jibiat-marchand.com/retour', 'bon.exemple.ci, *'] as $bad) {
            $this->putJson(self::URL, ['redirect_hosts' => $bad])->assertJsonValidationErrors('redirect_hosts');
        }
        $this->assertSame(0, PlatformSetting::query()->where('key', 'like', 'marchand_link.%')->count());
    }

    public function test_addresses_set_in_console_are_used(): void
    {
        Sanctum::actingAs($this->root);
        $this->putJson(self::URL, [
            'url' => 'https://preprod.jibiat-marchand.com/', 'api_url' => 'https://api.preprod.jibiat-marchand.com',
            'redirect_hosts' => 'Preprod.Jibiat-Marchand.com, *.preprod.jibiat-marchand.com',
        ])->assertOk()
            ->assertJsonPath('data.url.value', 'https://preprod.jibiat-marchand.com')
            ->assertJsonPath('data.url.source', 'console')
            ->assertJsonPath('data.url.server', 'https://jibiat-marchand.com')
            ->assertJsonPath('data.redirect_hosts.value', 'preprod.jibiat-marchand.com, *.preprod.jibiat-marchand.com');

        $this->assertSame('https://api.preprod.jibiat-marchand.com', $this->link()->apiUrl());
        $this->assertSame('https://preprod.jibiat-marchand.com/creer-ma-boutique?partenaire=rapide', $this->company->refresh()->jibiatMarchandInviteUrl());

        // Retour de la connexion en un clic : seuls les domaines de la console sont acceptés
        $domain = config('platform.domain');
        config(['platform.domain' => 'jibiat.test']);
        $client = fn (string $redirect) => $this->getJson('http://rapide.jibiat.test/api/public/connect/client?'.http_build_query(['client_id' => 'jibiat-marchand', 'redirect_uri' => $redirect]));
        $client('https://boutique.preprod.jibiat-marchand.com/gestion/livraisons/entreprises')->assertOk();
        $client('https://boutique.jibiat-marchand.com/gestion/livraisons/entreprises')->assertStatus(422);

        config(['platform.domain' => $domain]);
        $this->deleteJson(self::URL.'/redirect_hosts')->assertOk()->assertJsonPath('data.redirect_hosts.source', 'env');
        config(['platform.domain' => 'jibiat.test']);
        $client('https://boutique.jibiat-marchand.com/gestion/livraisons/entreprises')->assertOk();
    }

    public function test_only_the_owner_reads_and_changes_the_link(): void
    {
        foreach ([Role::PlatformSupport, Role::PlatformAccountant] as $role) {
            Sanctum::actingAs(User::factory()->withRole($role)->create(['company_id' => null]));
            $this->getJson(self::URL)->assertForbidden();
            $this->putJson(self::URL, ['premium_secret' => self::SECRET])->assertForbidden();
            $this->deleteJson(self::URL.'/premium_secret')->assertForbidden();
        }
        Sanctum::actingAs($this->admin);
        $this->getJson(self::URL)->assertForbidden();
        $this->assertNull($this->link()->premiumSecret());
    }
}

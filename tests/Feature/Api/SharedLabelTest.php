<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\ApiKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Étiquette à imprimer sans connexion (contrat 1.5, « label_url ») : lien signé donné par l'API publique à
 * Jibiat Marchand, page /etiquette-partagee/{id} qui lit les seules données de l'étiquette.
 */
class SharedLabelTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        [, $this->key] = ApiKey::issue($this->merchant, 'Jibiat Marchand', ['orders:read', 'orders:write'], $this->merchantUser);
    }

    private function labelUrl(string $trackingCode): ?string
    {
        return $this->getJson('/api/public/v1/orders/'.$trackingCode, ['Authorization' => 'Bearer '.$this->key])
            ->assertOk()->json('data.label_url');
    }

    /** Adresse de l'API lue par la page partagée, avec la signature du lien */
    private function apiOf(string $labelUrl): string
    {
        // Forme lue par Jibiat Marchand : /etiquette-partagee/{course}/{expiration}/{jeton}
        $this->assertSame(1, preg_match('#^/etiquette-partagee/(\d+)/(\d{9,})/([0-9a-f]+)$#', (string) parse_url($labelUrl, PHP_URL_PATH), $m), $labelUrl);
        $this->assertNull(parse_url($labelUrl, PHP_URL_QUERY));

        return '/api/public/v1/labels/'.$m[1].'?expires='.$m[2].'&signature='.$m[3];
    }

    public function test_the_label_link_opens_without_login_and_expires(): void
    {
        $order = $this->createOrder(['recipient_name' => 'Fatou Diallo', 'delivery_address' => 'Cité Arcades']);

        $url = $this->labelUrl($order->tracking_code);
        $this->assertStringStartsWith($this->company->url('/etiquette-partagee/'.$order->id.'/'), (string) $url);
        // Même lien toute la journée : le webhook ne change pas à chaque lecture
        $this->assertSame($url, $this->labelUrl($order->tracking_code));

        $this->getJson($this->apiOf($url))->assertOk()
            ->assertJsonPath('data.order.tracking_code', $order->tracking_code)
            ->assertJsonPath('data.order.recipient.name', 'Fatou Diallo')
            ->assertJsonPath('data.order.delivery.address', 'Cité Arcades')
            ->assertJsonPath('data.company.name', $this->company->name)
            // Rien d'autre que l'étiquette : ni livreurs, ni historique, ni notes
            ->assertJsonMissingPath('data.order.events')
            ->assertJsonMissingPath('data.order.delivery_code');

        // Signature fausse, autre course, lien expiré
        $this->getJson('/api/public/v1/labels/'.$order->id.'?expires=9999999999&signature=faux')->assertForbidden();
        $other = $this->createOrder();
        $this->getJson(str_replace('/labels/'.$order->id.'?', '/labels/'.$other->id.'?', $this->apiOf($url)))->assertForbidden();
        $this->travel(9)->days();
        $this->getJson($this->apiOf($url))->assertForbidden();
    }

    public function test_no_label_once_there_is_nothing_to_print(): void
    {
        $order = $this->createOrder();
        $url = $this->labelUrl($order->tracking_code);

        $order->forceFill(['status' => OrderStatus::Cancelled])->save();
        $this->assertNull($this->labelUrl($order->tracking_code));
        $this->getJson($this->apiOf($url))->assertNotFound();
    }
}

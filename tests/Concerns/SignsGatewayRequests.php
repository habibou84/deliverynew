<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Téléphone des paiements de test : sa clé (comme celle créée dans Android Keystore) signe chaque envoi.
 */
trait SignsGatewayRequests
{
    /** @var array<string, array{0: \OpenSSLAsymmetricKey, 1: string}> */
    private array $gatewayPhones = [];

    /**
     * Envoi signé par le téléphone $phone avec le code de liaison $token ; $shift : décalage de son horloge (secondes).
     *
     * @param  array<string, mixed>  $body
     */
    protected function gatewayPost(string $token, array $body, string $phone = 'phone', int $shift = 0): TestResponse
    {
        // Le téléphone n'a pas de session : seulement son jeton et sa clé
        $this->app['auth']->forgetGuards();
        [$private, $public] = $this->gatewayPhones[$phone] ??= $this->newGatewayPhone();
        $time = (string) (now()->getTimestamp() + $shift);
        openssl_sign($time."\n".json_encode($body), $signature, $private, OPENSSL_ALGO_SHA256);

        return $this->postJson('/api/webhooks/wave-notifications', $body, [
            'Authorization' => 'Bearer '.$token, 'X-Passerelle-Time' => $time, 'X-Passerelle-Key' => $public, 'X-Passerelle-Signature' => base64_encode($signature),
        ]);
    }

    /**
     * @return array{0: \OpenSSLAsymmetricKey, 1: string}
     */
    private function newGatewayPhone(): array
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $pem = openssl_pkey_get_details($private)['key'];

        return [$private, preg_replace('/-----[A-Z ]+-----|\s/', '', $pem)];
    }
}

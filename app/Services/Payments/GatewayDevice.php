<?php

namespace App\Services\Payments;

use App\Models\Company;
use App\Models\PlatformSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Identité du téléphone des paiements (application Passerelle), celui de la plateforme ($company null) comme celui
 * de chaque agence.
 *
 * Le code de liaison seul ne suffit pas : à la liaison, le téléphone crée une clé qui ne peut pas en sortir (Android
 * Keystore) et signe chaque envoi (heure et contenu). La première clé présentée avec le code est retenue ; ensuite
 * seul ce téléphone est écouté. Un code de liaison volé ou recopié ne permet donc ni d'annoncer un paiement ni de
 * répondre à sa place. Une ancienne application (sans signature) reste écoutée tant qu'aucune clé n'est retenue,
 * mais ne peut plus répondre « Reçu » ou « Non reçu ».
 *
 * Répondre depuis le téléphone demande en plus un code choisi sur le téléphone à la mise en route : celui qui a le
 * téléphone en main sans connaître le code ne valide rien.
 */
class GatewayDevice
{
    /** Écart toléré entre l'heure du téléphone et celle du serveur (secondes) */
    public const WINDOW = 300;

    /** Codes faux d'affilée avant le blocage, et durée du blocage (secondes) */
    public const PIN_ATTEMPTS = 5;

    public const PIN_LOCK = 900;

    /**
     * Vérifie la signature de l'envoi. null : envoi accepté ; sinon la réponse de refus.
     */
    public function check(Request $request, ?Company $company): ?JsonResponse
    {
        $stored = $this->key($company);
        $key = (string) $request->header('X-Passerelle-Key');
        $signature = (string) $request->header('X-Passerelle-Signature');
        $time = (string) $request->header('X-Passerelle-Time');

        if ($key === '' && $signature === '') {
            return $stored === null ? null : $this->refuse(401, 'Ce code de liaison appartient à un téléphone protégé : installez la dernière application Passerelle, puis reliez de nouveau le téléphone depuis la console.');
        }
        if (! ctype_digit($time) || abs(now()->getTimestamp() - (int) $time) > self::WINDOW) {
            // L'application règle son heure sur celle du serveur et recommence
            return response()->json(['message' => 'L\'heure du téléphone est décalée.', 'server_time' => now()->getTimestamp()], 409);
        }
        if (! self::verify($key, $signature, $time."\n".$request->getContent())) {
            return $this->refuse(401, 'Signature du téléphone refusée : reliez de nouveau le téléphone depuis la console.');
        }
        if ($stored === null) {
            $this->put($company, 'key', $key);

            return null;
        }

        return hash_equals($stored, $key) ? null : $this->refuse(401, 'Un autre téléphone est déjà relié avec ce code : créez un nouveau code de liaison dans la console.');
    }

    /** Le téléphone relié signe ses envois (application à jour) */
    public function protected(?Company $company): bool
    {
        return $this->key($company) !== null;
    }

    public function pinSet(?Company $company): bool
    {
        return $this->pin($company) !== null;
    }

    /**
     * Code choisi sur le téléphone (4 à 8 chiffres). Le changer demande l'ancien. null : enregistré ; sinon le refus.
     */
    public function setPin(?Company $company, string $pin, ?string $old): ?JsonResponse
    {
        if (! $this->protected($company)) {
            return $this->outdated();
        }
        if ($this->pinSet($company) && ($refusal = $this->checkPin($company, $old)) !== null) {
            return $refusal;
        }
        $this->put($company, 'pin', Hash::make($pin));

        return null;
    }

    /**
     * Code demandé pour répondre depuis le téléphone. null : bon code ; sinon le refus (faux, bloqué, pas encore choisi).
     */
    public function checkPin(?Company $company, ?string $pin): ?JsonResponse
    {
        if (! $this->protected($company)) {
            return $this->outdated();
        }
        if (($hash = $this->pin($company)) === null) {
            return $this->refuse(409, 'Choisissez d\'abord le code de validation dans l\'application Passerelle.', 'pin_missing');
        }
        $limiter = 'gateway-pin:'.($company?->id ?? 'platform');
        if (RateLimiter::tooManyAttempts($limiter, self::PIN_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limiter) / 60);

            return $this->refuse(429, "Trop de codes faux : réessayez dans {$minutes} min, ou répondez depuis la console.", 'pin_locked');
        }
        if (! filled($pin) || ! Hash::check((string) $pin, $hash)) {
            RateLimiter::hit($limiter, self::PIN_LOCK);
            $left = RateLimiter::remaining($limiter, self::PIN_ATTEMPTS);

            return $this->refuse(403, $left > 0 ? "Code faux. Encore {$left} essai(s)." : 'Code faux. Réponse bloquée pendant 15 minutes.', 'pin_wrong');
        }
        RateLimiter::clear($limiter);

        return null;
    }

    /** Téléphone délié ou relié de nouveau : la clé et le code repartent de zéro */
    public function forget(?Company $company): void
    {
        if ($company !== null) {
            $company->forceFill(['wave_gateway_key' => null, 'wave_gateway_pin' => null])->save();
        } else {
            PlatformSetting::put('wave.gateway_key', null);
            PlatformSetting::put('wave.gateway_pin', null);
        }
        RateLimiter::clear('gateway-pin:'.($company?->id ?? 'platform'));
    }

    /**
     * Signature ECDSA (courbe P-256, SHA-256) du téléphone ; $key : clé publique (DER, base64), $signature : DER, base64.
     */
    public static function verify(string $key, string $signature, string $data): bool
    {
        $der = base64_decode($key, true);
        $raw = base64_decode($signature, true);
        if ($der === false || $raw === false || $der === '' || $raw === '' || strlen($der) > 200) {
            return false;
        }
        $public = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n");
        if ($public === false) {
            return false;
        }
        $details = openssl_pkey_get_details($public);
        if (($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC || ($details['ec']['curve_name'] ?? null) !== 'prime256v1') {
            return false;
        }

        return openssl_verify($data, $raw, $public, OPENSSL_ALGO_SHA256) === 1;
    }

    private function outdated(): JsonResponse
    {
        return $this->refuse(426, 'Installez la dernière application Passerelle et reliez de nouveau le téléphone pour répondre d\'ici. En attendant, répondez depuis la console.', 'outdated');
    }

    private function refuse(int $status, string $message, ?string $code = null): JsonResponse
    {
        return response()->json(array_filter(['message' => $message, 'code' => $code]), $status);
    }

    private function key(?Company $company): ?string
    {
        $key = $company !== null ? $company->wave_gateway_key : PlatformSetting::get('wave.gateway_key');

        return filled($key) ? (string) $key : null;
    }

    private function pin(?Company $company): ?string
    {
        $pin = $company !== null ? $company->wave_gateway_pin : PlatformSetting::get('wave.gateway_pin');

        return filled($pin) ? (string) $pin : null;
    }

    private function put(?Company $company, string $what, string $value): void
    {
        if ($company !== null) {
            $company->forceFill(["wave_gateway_{$what}" => $value])->save();
        } else {
            PlatformSetting::put("wave.gateway_{$what}", $value);
        }
    }
}

<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Conditions du parrainage sur Jibiat Marchand (contrat 1.25, « referral-terms ») : la part de l'abonnement versée
 * aux entreprises se décide dans la console de Jibiat Marchand, qui peut aussi la couper. Lues chez lui toutes les
 * dix minutes ; injoignable, la dernière réponse connue sert, puis les valeurs du serveur.
 */
class ReferralTerms
{
    public const PATH = '/api/partners/v1/referral-terms';

    private const FRESH = 'jibiat-marchand:referral-terms';

    private const LAST = 'jibiat-marchand:referral-terms:last';

    /**
     * @return array{enabled: bool, rate: float, months: int, bonus_days: int}
     */
    public function get(): array
    {
        if (config('services.jibiat_marchand.referral_terms') !== 'remote') {
            return $this->fallback();
        }

        return Cache::remember(self::FRESH, now()->addMinutes(10), function () {
            $remote = $this->fetch();
            if ($remote !== null) {
                Cache::forever(self::LAST, $remote);

                return $remote;
            }

            return Cache::get(self::LAST) ?? $this->fallback();
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::FRESH);
    }

    /**
     * @return array{enabled: bool, rate: float, months: int, bonus_days: int}|null
     */
    private function fetch(): ?array
    {
        $base = app(MarchandLink::class)->apiUrl();
        if ($base === '') {
            return null;
        }
        try {
            $data = Http::baseUrl($base)->acceptJson()->timeout(5)->connectTimeout(3)->withoutRedirecting()->get(self::PATH)->json('data');
        } catch (Throwable) {
            return null;
        }
        if (! is_array($data) || ! isset($data['enabled'], $data['rate'], $data['months'])) {
            return null;
        }
        $enabled = (bool) $data['enabled'] && (float) $data['rate'] > 0;

        return [
            'enabled' => $enabled,
            'rate' => $enabled ? (float) $data['rate'] : 0.0,
            'months' => (int) $data['months'],
            'bonus_days' => (int) ($data['bonus_days'] ?? 30),
        ];
    }

    /**
     * @return array{enabled: bool, rate: float, months: int, bonus_days: int}
     */
    private function fallback(): array
    {
        $rate = (float) config('services.jibiat_marchand.referral_rate');

        return ['enabled' => $rate > 0, 'rate' => $rate, 'months' => (int) config('services.jibiat_marchand.referral_months'), 'bonus_days' => 30];
    }
}

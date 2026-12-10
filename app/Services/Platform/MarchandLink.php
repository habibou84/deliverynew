<?php

namespace App\Services\Platform;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Liaison avec Jibiat Marchand : les deux secrets partagés (cartes Membre Premium, connexion directe) et les adresses
 * de Jibiat Marchand. Le Propriétaire les règle dans la console ; sans valeur dans la console, celle du fichier .env
 * du serveur sert. Les secrets de la console sont gardés chiffrés avec la clé du serveur (APP_KEY) et ne sont jamais
 * renvoyés au navigateur : seulement leur empreinte, à comparer avec celle affichée par la console de Jibiat Marchand.
 */
class MarchandLink
{
    public const SECRETS = ['premium_secret', 'connect_secret'];

    public const ADDRESSES = ['url', 'api_url', 'redirect_hosts'];

    /** Longueur minimale d'un secret saisi dans la console */
    public const SECRET_MIN = 32;

    private const PREFIX = 'marchand_link.';

    /** Valeur du serveur (.env) de chaque réglage */
    private const CONFIG = [
        'premium_secret' => 'services.jibiat_marchand.premium_secret',
        'connect_secret' => 'connect.clients.jibiat-marchand.secret',
        'url' => 'services.jibiat_marchand.url',
        'api_url' => 'services.jibiat_marchand.api_url',
        'redirect_hosts' => 'connect.clients.jibiat-marchand.redirect_hosts',
    ];

    /** @var array<string, string|null>|null réglages de la console, lus une fois par requête */
    private ?array $stored = null;

    public function premiumSecret(): ?string
    {
        return $this->secret('premium_secret');
    }

    public function connectSecret(): ?string
    {
        return $this->secret('connect_secret');
    }

    /** Site de Jibiat Marchand (lien d'invitation des e-commerçants) */
    public function url(): string
    {
        return rtrim($this->stored('url') ?? (string) config(self::CONFIG['url']), '/');
    }

    /** API serveur à serveur de Jibiat Marchand */
    public function apiUrl(): string
    {
        return rtrim($this->stored('api_url') ?? (string) config(self::CONFIG['api_url']), '/');
    }

    /**
     * Hôtes acceptés pour l'adresse de retour de la connexion en un clic (« *. » : tous les sous-domaines).
     *
     * @return list<string>
     */
    public function redirectHosts(): array
    {
        $stored = $this->stored('redirect_hosts');

        return $stored !== null ? self::hosts($stored) : array_values((array) config(self::CONFIG['redirect_hosts'], []));
    }

    /**
     * @return list<string>
     */
    public static function hosts(string $list): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $h) => strtolower(trim($h)), explode(',', $list)))));
    }

    /**
     * Enregistre les valeurs données (les autres ne changent pas). Les secrets sont chiffrés.
     *
     * @param  array<string, string|null>  $values
     */
    public function save(array $values): void
    {
        foreach ($values as $field => $value) {
            if (blank($value) || ! isset(self::CONFIG[$field])) {
                continue;
            }
            $value = trim((string) $value);
            PlatformSetting::put(self::PREFIX.$field, match (true) {
                in_array($field, self::SECRETS, true) => Crypt::encryptString($value),
                $field === 'redirect_hosts' => implode(',', self::hosts($value)),
                default => rtrim($value, '/'),
            });
        }
        $this->stored = null;
    }

    /** Retire la valeur de la console : celle du serveur (.env) sert de nouveau */
    public function reset(string $field): void
    {
        PlatformSetting::query()->where('key', self::PREFIX.$field)->delete();
        $this->stored = null;
    }

    /**
     * Ce que la console voit : jamais un secret, seulement s'il est réglé, d'où il vient et son empreinte.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $state = [];
        foreach (self::SECRETS as $field) {
            $secret = $this->secret($field);
            $state[$field] = [
                'ready' => $secret !== null,
                'source' => $secret === null ? null : $this->source($field),
                'fingerprint' => $secret !== null ? self::fingerprint($secret) : null,
                'unreadable' => $this->stored($field) !== null && $this->decrypt($field) === null,
            ];
        }
        $state['url'] = ['value' => $this->url(), 'source' => $this->source('url'), 'server' => rtrim((string) config(self::CONFIG['url']), '/')];
        $state['api_url'] = ['value' => $this->apiUrl(), 'source' => $this->source('api_url'), 'server' => rtrim((string) config(self::CONFIG['api_url']), '/')];
        $state['redirect_hosts'] = [
            'value' => implode(', ', $this->redirectHosts()), 'source' => $this->source('redirect_hosts'),
            'server' => implode(', ', (array) config(self::CONFIG['redirect_hosts'], [])),
        ];

        return $state;
    }

    /** Empreinte d'un secret : la même des deux côtés quand les deux applications ont le même secret */
    public static function fingerprint(string $secret): string
    {
        return strtoupper(implode('-', str_split(substr(hash('sha256', $secret), 0, 8), 4)));
    }

    private function secret(string $field): ?string
    {
        $secret = $this->decrypt($field) ?? config(self::CONFIG[$field]);

        return filled($secret) ? (string) $secret : null;
    }

    private function decrypt(string $field): ?string
    {
        $stored = $this->stored($field);
        if ($stored === null) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return null; // clé du serveur changée : à saisir de nouveau
        }
    }

    private function source(string $field): string
    {
        $console = in_array($field, self::SECRETS, true) ? $this->decrypt($field) : $this->stored($field);

        return $console !== null ? 'console' : 'env';
    }

    private function stored(string $field): ?string
    {
        $this->stored ??= PlatformSetting::query()->where('key', 'like', self::PREFIX.'%')->pluck('value', 'key')->all();
        $value = $this->stored[self::PREFIX.$field] ?? null;

        return filled($value) ? (string) $value : null;
    }
}

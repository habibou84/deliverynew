<?php

namespace App\Services\Platform;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Application Android « Jibiat Livreur » proposée au téléchargement (jibiat.com/app/livreur) : la dernière version,
 * envoyée par le workflow GitHub à chaque mise à jour, signée avec la même clé pour s'installer par-dessus.
 * L'application « Passerelle » du téléphone des paiements est déposée et servie de la même façon (passerelle()).
 */
class CourierApk
{
    public const COURIER = 'livreur';

    public const GATEWAY = 'passerelle';

    private readonly string $file;

    private readonly string $meta;

    public function __construct(private readonly string $name = self::COURIER)
    {
        $this->file = "apps/{$name}.apk";
        $this->meta = "apps/{$name}.json";
    }

    /** Application Passerelle (téléphone des paiements) */
    public static function passerelle(): self
    {
        return new self(self::GATEWAY);
    }

    /**
     * Dernière version de la Passerelle, pour les écrans où l'on relie le téléphone des paiements.
     *
     * @return array{version_name: string, published_at: string, download_url: string}|null
     */
    public static function gatewayLink(): ?array
    {
        $app = self::passerelle()->latest();

        return $app ? ['version_name' => $app['version_name'], 'published_at' => $app['published_at'], 'download_url' => url('/app/passerelle.apk')] : null;
    }

    /** @return array{version_code: int, version_name: string, size: int, published_at: string}|null */
    public function latest(): ?array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($this->file) || ! $disk->exists($this->meta)) {
            return null;
        }
        $meta = json_decode((string) $disk->get($this->meta), true);

        return is_array($meta) ? $meta : null;
    }

    public function path(): string
    {
        return Storage::disk('local')->path($this->file);
    }

    /** @return array{version_code: int, version_name: string, size: int, published_at: string} */
    public function publish(UploadedFile $file, int $versionCode, string $versionName): array
    {
        // Une APK est une archive ZIP
        if (file_get_contents($file->getRealPath(), false, null, 0, 2) !== 'PK') {
            throw new RuntimeException('Ce fichier n\'est pas une application Android.');
        }
        $current = $this->latest();
        if ($current !== null && $versionCode <= $current['version_code']) {
            throw new RuntimeException("Version {$versionCode} déjà dépassée (en ligne : {$current['version_code']}).");
        }

        $disk = Storage::disk('local');
        $disk->putFileAs('apps', $file, "{$this->name}.apk.part");
        $disk->move("apps/{$this->name}.apk.part", $this->file.'.new');
        $disk->delete($this->file);
        $disk->move($this->file.'.new', $this->file);

        $meta = ['version_code' => $versionCode, 'version_name' => $versionName, 'size' => (int) $disk->size($this->file), 'published_at' => now()->toIso8601String()];
        $disk->put($this->meta, json_encode($meta));

        return $meta;
    }
}

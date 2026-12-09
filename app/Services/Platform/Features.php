<?php

namespace App\Services\Platform;

use App\Enums\PlatformFeature;
use App\Models\Company;
use App\Models\FeatureOverride;
use App\Models\PlatformSetting;

/**
 * Registre des fonctionnalités : dit si une entreprise a droit à une fonctionnalité, et pourquoi. Quatre niveaux, le
 * premier qui tranche gagne : l'interrupteur général de la plateforme, l'exception de la console pour l'entreprise
 * (offerte ou coupée), puis la formule (ou le Pro à la course livrée ; sans formule, tout).
 */
class Features
{
    /** Réglage de la plateforme : {"cle": false} pour une fonctionnalité éteinte partout */
    public const SWITCHES = 'features.switches';

    public const BY_SWITCH = 'switch';

    public const BY_OFFER = 'offered';

    public const BY_CUT = 'cut';

    public const BY_PLAN = 'plan';

    public const BY_PRO = 'pro';

    public const BY_NO_PLAN = 'unlimited';

    /** @var array<string, bool>|null */
    private ?array $switches = null;

    /** @var array<int, array<string, FeatureOverride>> */
    private array $overrides = [];

    public function allows(Company $company, PlatformFeature $feature): bool
    {
        return $this->state($company, $feature)['on'];
    }

    /**
     * État d'une fonctionnalité pour une entreprise et niveau qui l'a décidé.
     *
     * @return array{on: bool, source: string, until: ?string, reason: ?string}
     */
    public function state(Company $company, PlatformFeature $feature): array
    {
        $state = fn (bool $on, string $source, ?FeatureOverride $o = null) => [
            'on' => $on, 'source' => $source, 'until' => $o?->until?->toDateString(), 'reason' => $o?->reason,
        ];
        if (! $this->enabled($feature)) {
            return $state(false, self::BY_SWITCH);
        }
        if ($override = $this->override($company, $feature)) {
            return $state($override->state === FeatureOverride::ON, $override->state === FeatureOverride::ON ? self::BY_OFFER : self::BY_CUT, $override);
        }
        // À la course livrée : tous les modules avec le Pro, aucun sans
        if ($company->isPerDelivery()) {
            return $state(app(DeliveryBilling::class)->proActive($company), self::BY_PRO);
        }
        // Sans formule : aucune limite
        if ($company->plan_id === null) {
            return $state(true, self::BY_NO_PLAN);
        }

        return $state((bool) $company->loadMissing('plan')->plan?->includes($feature), self::BY_PLAN);
    }

    /** Interrupteur général : allumée tant qu'elle n'a pas été éteinte pour toute la plateforme */
    public function enabled(PlatformFeature $feature): bool
    {
        $this->switches ??= (array) json_decode((string) PlatformSetting::get(self::SWITCHES, '{}'), true);

        return ($this->switches[$feature->value] ?? true) !== false;
    }

    public function switch(PlatformFeature $feature, bool $enabled): void
    {
        $switches = (array) json_decode((string) PlatformSetting::get(self::SWITCHES, '{}'), true);
        if ($enabled) {
            unset($switches[$feature->value]);
        } else {
            $switches[$feature->value] = false;
        }
        PlatformSetting::put(self::SWITCHES, json_encode((object) $switches));
        $this->forget();
    }

    /** Exception en cours pour l'entreprise (ni terminée, ni dépassée : la date de fin est comprise) */
    public function override(Company $company, PlatformFeature $feature): ?FeatureOverride
    {
        $this->overrides[$company->id] ??= FeatureOverride::query()->where('company_id', $company->id)->whereNull('ended_at')
            ->orderBy('id')->get()->keyBy('feature')->all();
        $override = $this->overrides[$company->id][$feature->value] ?? null;
        if ($override?->until !== null && $override->until->toDateString() < now($company->timezone)->toDateString()) {
            return null;
        }

        return $override;
    }

    /** Oublie ce qui est gardé en mémoire (après un changement d'interrupteur ou d'exception) */
    public function forget(): void
    {
        $this->switches = null;
        $this->overrides = [];
    }
}

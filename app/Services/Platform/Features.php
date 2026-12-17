<?php

namespace App\Services\Platform;

use App\Enums\CompanyStatus;
use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Models\AppOption;
use App\Models\Company;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\FeatureOfferEnding;
use Illuminate\Support\Facades\Notification;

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

    public const BY_BASE = 'base';

    public const BY_GRANT = 'grant';

    /** En bêta : fermée à toutes, sauf aux entreprises à qui Jibiat l'offre */
    public const BY_BETA = 'beta';

    /** Réglage de plateforme : clés des fonctionnalités en bêta (JSON) */
    public const BETA = 'features.beta';

    /** Option payante de la formule, demandée par l'entreprise et acceptée par Jibiat */
    public const BY_OPTION = 'option';

    /** Le Support offre une fonctionnalité pour cette durée au plus (jours) ; au-delà : Propriétaire */
    public const SUPPORT_MAX_DAYS = 14;

    /** Rappel au Propriétaire avant la fin d'une fonctionnalité offerte (jours) */
    public const REMIND_DAYS = 3;

    /** @var array<string, bool>|null */
    private ?array $switches = null;

    /** @var list<string>|null */
    private ?array $beta = null;

    /** @var array<int, array<string, FeatureOverride>> */
    private array $overrides = [];

    /** @var array<int, list<string>> Options payantes actives, par entreprise */
    private array $options = [];

    public function allows(Company $company, PlatformFeature $feature): bool
    {
        return $this->state($company, $feature)['on'];
    }

    /**
     * État d'une fonctionnalité pour une entreprise et niveau qui l'a décidé.
     *
     * @return array{on: bool, source: string, until: ?string, reason: ?string, via: ?string}
     */
    public function state(Company $company, PlatformFeature $feature): array
    {
        $state = fn (bool $on, string $source, ?FeatureOverride $o = null) => [
            'on' => $on, 'source' => $source, 'until' => $o?->until?->toDateString(), 'reason' => $o?->reason, 'via' => null,
        ];
        if (! $this->enabled($feature)) {
            return $state(false, self::BY_SWITCH);
        }
        if ($override = $this->override($company, $feature)) {
            return $state($override->state === FeatureOverride::ON, $override->state === FeatureOverride::ON ? self::BY_OFFER : self::BY_CUT, $override);
        }
        // En bêta : seules les entreprises choisies (« Offrir ») y ont accès, quelle que soit leur formule
        if ($this->beta($feature)) {
            return $state(false, self::BY_BETA);
        }
        // La formule ne compte que pour une entreprise à l'abonnement qui en a une
        $onPlan = ! $company->isPerDelivery() && $company->plan_id !== null;
        $mode = $onPlan ? ($company->loadMissing('plan')->plan?->mode($feature) ?? Plan::NONE) : null;

        // En option payante dans la formule : active une fois acceptée par Jibiat
        if ($mode === Plan::OPTION) {
            return $state(in_array($feature->value, $this->activeOptions($company), true), self::BY_OPTION);
        }
        // Sur autorisation : fermée tant que Jibiat (ou la formule) ne l'accorde pas ; de base : ouverte à toutes,
        // sauf formule qui la retire
        if ($feature->tier() === PlatformFeature::GRANT) {
            // Réglage d'installation (tests, démonstrations) : accordée d'office à toutes
            if (in_array($feature->value, (array) config('platform.features_granted', []), true)) {
                return $state(true, self::BY_BASE);
            }

            return $mode === Plan::INCLUDED ? $state(true, self::BY_PLAN) : $state(false, self::BY_GRANT);
        }
        if ($feature->tier() === PlatformFeature::BASE) {
            return $mode === Plan::NONE ? $state(false, self::BY_PLAN) : $state(true, self::BY_BASE);
        }
        if ($mode === Plan::INCLUDED || $mode === Plan::NONE) {
            return $state($mode === Plan::INCLUDED, self::BY_PLAN);
        }
        // Détail d'un module : il le suit (formule, Pro, exception ou interrupteur du module)
        if ($parent = $feature->parent()) {
            return [...$this->state($company, $parent), 'via' => $parent->value];
        }

        // À la course livrée : tous les modules avec le Pro, aucun sans ; sans formule : aucune limite
        return $company->isPerDelivery()
            ? $state(app(DeliveryBilling::class)->proActive($company), self::BY_PRO)
            : $state(true, self::BY_NO_PLAN);
    }

    /**
     * À l'abonnement, modules « PRO » : compris dans une formule payante proposée mais pas dans la formule par défaut
     * (sans formule par défaut : ceux qui manquent à la formule de l'entreprise). Marqués « PRO » dans le menu et les
     * réglages ; un module qui manque y reste, et sa page dit quelle formule le contient. Null : à la course livrée
     * (voir DeliveryBilling::glance) ou sans formule.
     *
     * @return array{features: list<string>, plans: array<string, string>, labels: array<string, string>}|null
     */
    public function planPro(Company $company): ?array
    {
        if ($company->isPerDelivery() || $company->plan_id === null) {
            return null;
        }
        $paid = Plan::query()->where('is_active', true)->orderBy('position')->orderBy('price_monthly')->get()
            ->reject(fn (Plan $plan) => $plan->isFree() || $plan->isPercent());
        $base = Plan::fallback();
        $features = [];
        $plans = [];
        $labels = [];
        foreach (PlatformFeature::modules() as $feature) {
            if ($feature->parent() !== null || ! $this->enabled($feature)) {
                continue;
            }
            $offer = $paid->first(fn (Plan $plan) => $plan->mode($feature) === Plan::INCLUDED);
            if ($offer === null || ($base !== null && $base->mode($feature) === Plan::INCLUDED)) {
                continue;
            }
            $has = $company->hasFeature($feature);
            if ($base === null && $has) {
                continue;
            }
            $features[] = $feature->value;
            $labels[$feature->value] = $feature->label();
            if (! $has) {
                $plans[$feature->value] = $offer->name;
            }
        }

        return ['features' => $features, 'plans' => $plans, 'labels' => $labels];
    }

    /** Interrupteur général : allumée tant qu'elle n'a pas été éteinte pour toute la plateforme */
    public function enabled(PlatformFeature $feature): bool
    {
        $this->switches ??= (array) json_decode((string) PlatformSetting::get(self::SWITCHES, '{}'), true);

        return ($this->switches[$feature->value] ?? true) !== false;
    }

    /** En bêta : réservée aux entreprises choisies par Jibiat */
    public function beta(PlatformFeature $feature): bool
    {
        $this->beta ??= (array) json_decode((string) PlatformSetting::get(self::BETA, '[]'), true);

        return in_array($feature->value, $this->beta, true);
    }

    public function setBeta(PlatformFeature $feature, bool $beta): void
    {
        $keys = array_values(array_diff((array) json_decode((string) PlatformSetting::get(self::BETA, '[]'), true), [$feature->value]));
        if ($beta) {
            $keys[] = $feature->value;
        }
        PlatformSetting::put(self::BETA, json_encode($keys));
        $this->forget();
        app(FeatureEffects::class)->afterSwitch($feature);
    }

    /**
     * Même décision pour plusieurs entreprises (actions groupées de la console).
     *
     * @param  list<int>  $companyIds
     */
    public function decideMany(array $companyIds, PlatformFeature $feature, ?string $state, ?string $until, ?string $reason, ?User $by): int
    {
        $companies = Company::query()->whereIn('id', $companyIds)->get();
        $companies->each(fn (Company $company) => $this->decide($company, $feature, $state, $until, $reason, $by));

        return $companies->count();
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
        app(FeatureEffects::class)->afterSwitch($feature);
    }

    /** @return list<string> Clés des options payantes actives de l'entreprise */
    private function activeOptions(Company $company): array
    {
        return $this->options[$company->id] ??= AppOption::query()->where('company_id', $company->id)
            ->where('status', AppOption::ACTIVE)->pluck('platform')->all();
    }

    /** Exception en cours pour l'entreprise (ni terminée, ni dépassée : la date de fin est comprise) */
    public function override(Company $company, PlatformFeature $feature): ?FeatureOverride
    {
        $this->overrides[$company->id] ??= FeatureOverride::query()->with('author:id,name')->where('company_id', $company->id)->whereNull('ended_at')
            ->orderBy('id')->get()->keyBy('feature')->all();
        $override = $this->overrides[$company->id][$feature->value] ?? null;
        if ($override?->until !== null && $override->until->toDateString() < now($company->timezone)->toDateString()) {
            return null;
        }

        return $override;
    }

    /**
     * Décision de la console pour une entreprise : offrir (on), couper (off) ou revenir à la formule (null).
     * L'exception en cours est terminée et gardée pour l'historique.
     */
    public function decide(Company $company, PlatformFeature $feature, ?string $state, ?string $until, ?string $reason, ?User $by): ?FeatureOverride
    {
        FeatureOverride::query()->where('company_id', $company->id)->where('feature', $feature->value)->whereNull('ended_at')
            ->get()->each(fn (FeatureOverride $o) => $o->update(['ended_at' => now(), 'ended_by' => $by?->id]));
        $this->forget();
        $override = $state === null ? null : FeatureOverride::create([
            'company_id' => $company->id, 'feature' => $feature->value, 'state' => $state, 'until' => $until,
            'reason' => (string) $reason, 'created_by' => $by?->id,
        ]);
        app(FeatureEffects::class)->afterChange($company, $feature);

        return $override;
    }

    /**
     * Entreprises actives qui n'ont pas droit à une fonctionnalité (coupée par la console, retirée par leur formule,
     * en bêta sans y être invitées…), pour filtrer une requête. Null : éteinte pour toute la plateforme.
     *
     * @return list<int>|null
     */
    public function cutCompanyIds(PlatformFeature $feature): ?array
    {
        if (! $this->enabled($feature)) {
            return null;
        }

        $this->prime();

        return Company::query()->with('plan')->where('status', CompanyStatus::Active->value)->orderBy('id')->get()
            ->reject(fn (Company $company) => $this->allows($company, $feature))->pluck('id')->all();
    }

    /**
     * Fonctionnalités d'une entreprise, avec l'état et le niveau qui le décide (fiche de la console).
     *
     * @return list<array<string, mixed>>
     */
    public function forCompany(Company $company): array
    {
        return array_map(function (PlatformFeature $f) use ($company) {
            $override = $this->override($company, $f);

            return [
                'key' => $f->value,
                'label' => $f->label(),
                'description' => $f->description(),
                'family' => $f->family(),
                'tier' => $f->tier(),
                'parent' => $f->parent()?->value,
                // Prix par mois si la formule de l'entreprise la propose en option
                'option_price' => $company->isPerDelivery() ? null : $company->loadMissing('plan')->plan?->optionPrice($f),
                ...$this->state($company, $f),
                'enabled' => $this->enabled($f),
                'override' => $override ? [
                    'state' => $override->state,
                    'until' => $override->until?->toDateString(),
                    'reason' => $override->reason,
                    'by' => $override->author?->name,
                    'since' => $override->created_at?->toIso8601String(),
                ] : null,
            ];
        }, PlatformFeature::cases());
    }

    /**
     * Catalogue de la console : chaque fonctionnalité, son interrupteur général, le nombre d'entreprises actives
     * qui y ont droit et le nombre d'exceptions en cours.
     *
     * @return array{features: list<array<string, mixed>>, companies: int}
     */
    public function catalogue(): array
    {
        $companies = Company::query()->with('plan')->where('status', CompanyStatus::Active->value)->get();
        $this->prime();
        $plans = Plan::query()->where('is_active', true)->get();
        $options = AppOption::query()->where('status', AppOption::ACTIVE)->get(['company_id', 'platform', 'price'])
            ->groupBy('company_id')->map(fn ($rows) => $rows->pluck('price', 'platform')->all())->all();
        $rows = array_map(function (PlatformFeature $f) use ($companies, $plans, $options) {
            $offered = $cut = $has = $paid = $revenue = 0;
            foreach ($companies as $company) {
                $state = $this->state($company, $f);
                $has += $state['on'] ? 1 : 0;
                if ($state['on'] && $state['source'] === self::BY_OPTION) {
                    $paid++;
                    $revenue += (int) ($options[$company->id][$f->value] ?? 0);
                }
                $offered += $state['source'] === self::BY_OFFER ? 1 : 0;
                $cut += $state['source'] === self::BY_CUT ? 1 : 0;
            }

            return [
                'key' => $f->value,
                'label' => $f->label(),
                'description' => $f->description(),
                'family' => $f->family(),
                'tier' => $f->tier(),
                'parent' => $f->parent()?->value,
                'enabled' => $this->enabled($f),
                'beta' => $this->beta($f),
                // Formules actives qui l'incluent, ou la proposent en option
                'plans_included' => $plans->filter(fn (Plan $p) => $p->mode($f) === Plan::INCLUDED || ($p->mode($f) === Plan::INHERIT && $p->includes($f->parent())))->count(),
                'plans_option' => $plans->filter(fn (Plan $p) => $p->mode($f) === Plan::OPTION)->count(),
                // Options payantes actives et ce qu'elles rapportent par mois
                'paid' => $paid,
                'paid_revenue' => $revenue,
                'companies' => $has,
                'offered' => $offered,
                'cut' => $cut,
            ];
        }, PlatformFeature::cases());

        return ['features' => $rows, 'companies' => $companies->count()];
    }

    /** Charge d'un coup les exceptions en cours de toutes les entreprises (listes de la console) */
    public function prime(): void
    {
        $all = FeatureOverride::query()->with('author:id,name')->whereNull('ended_at')->orderBy('id')->get()->groupBy('company_id');
        $ids = Company::query()->pluck('id');
        $this->overrides = $ids->mapWithKeys(fn ($id) => [$id => ($all[$id] ?? collect())->keyBy('feature')->all()])->all();
        $active = AppOption::query()->where('status', AppOption::ACTIVE)->get(['company_id', 'platform'])->groupBy('company_id');
        $this->options = $ids->mapWithKeys(fn ($id) => [$id => ($active[$id] ?? collect())->pluck('platform')->all()])->all();
    }

    /**
     * Tâche du jour : termine les exceptions dont la date est passée, et prévient le Propriétaire trois jours avant
     * la fin d'une fonctionnalité offerte.
     *
     * @return array{ended: int, reminded: int}
     */
    public function expire(): array
    {
        $ended = $reminded = 0;
        $open = FeatureOverride::query()->with('company')->whereNull('ended_at')->whereNotNull('until')->get();
        foreach ($open as $override) {
            if ($override->company === null) {
                continue;
            }
            $today = now($override->company->timezone)->toDateString();
            if ($override->until->toDateString() < $today) {
                $override->update(['ended_at' => now()]);
                if ($feature = PlatformFeature::tryFrom($override->feature)) {
                    app(FeatureEffects::class)->afterChange($override->company, $feature);
                }
                $ended++;
            } elseif ($override->state === FeatureOverride::ON && $override->reminded_at === null
                && $override->until->toDateString() <= now($override->company->timezone)->addDays(self::REMIND_DAYS)->toDateString()) {
                $owners = User::query()->whereNull('company_id')->where('status', 'active')->role(Role::SuperAdmin->value)->get();
                Notification::send($owners, new FeatureOfferEnding($override));
                $override->update(['reminded_at' => now()]);
                $reminded++;
            }
        }

        return ['ended' => $ended, 'reminded' => $reminded];
    }

    /** Oublie ce qui est gardé en mémoire (après un changement d'interrupteur ou d'exception) */
    public function forget(): void
    {
        $this->switches = null;
        $this->beta = null;
        $this->overrides = [];
        $this->options = [];
    }
}

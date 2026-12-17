<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlatformFeature;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Ai\JibiatAi;
use App\Services\Platform\AppOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Console du super administrateur : formules d'abonnement de la plateforme.
 */
class ConsolePlanController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = Plan::query()->withCount('companies')->orderBy('position')->orderBy('id')->get();

        return response()->json([
            'data' => $plans->map(fn (Plan $p) => $this->planData($p))->values(),
            'meta' => [
                'features' => array_map(fn (PlatformFeature $f) => [
                    'key' => $f->value, 'label' => $f->label(), 'description' => $f->description(),
                ], array_values(array_filter(PlatformFeature::modules(), fn (PlatformFeature $f) => $f->parent() === null))),
                // Réglage fin : détail des modules, fonctionnalités de base et sur autorisation, avec les choix possibles
                // (le premier est la règle de la fonctionnalité)
                'fine' => array_values(array_map(fn (PlatformFeature $f) => [
                    'key' => $f->value, 'label' => $f->label(), 'description' => $f->description(), 'family' => $f->family(),
                    'tier' => $f->tier(), 'parent' => $f->parent()?->value, 'parent_label' => $f->parent()?->label(), 'modes' => Plan::modesFor($f),
                ], array_filter(PlatformFeature::cases(), fn (PlatformFeature $f) => $f->parent() !== null || $f->tier() !== PlatformFeature::MODULE))),
                'trial_days' => (int) config('platform.trial_days'),
                'app_platforms' => array_map(fn ($p) => ['key' => $p, 'label' => AppOptions::LABELS[$p], 'soon' => in_array($p, AppOptions::SOON, true)], AppOptions::PLATFORMS),
                // Prix des actions de l'IA en points (réglés dans Console › Jibiat IA)
                'ai_prices' => app(JibiatAi::class)->prices(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $modes = $data['feature_modes'] ?? [];
        $prices = $data['feature_options'] ?? null;
        unset($data['feature_modes'], $data['feature_options']);
        $plan = Plan::create($data);
        $plan->update($plan->withModes($modes, $prices));
        $this->onlyDefault($plan);

        return response()->json(['data' => $this->planData($plan->loadCount('companies'))], 201);
    }

    public function update(Request $request, Plan $plan): JsonResponse
    {
        $data = $this->validated($request, $plan);
        $modes = $data['feature_modes'] ?? [];
        $prices = $data['feature_options'] ?? null;
        unset($data['feature_modes'], $data['feature_options']);
        $plan->fill($data);
        $plan->fill($plan->withModes($modes, $prices))->save();
        $this->onlyDefault($plan);

        return response()->json(['data' => $this->planData($plan->loadCount('companies'))]);
    }

    /**
     * Crée les formules proposées (Essentiel, Pro, Entreprise) quand il n'y en a encore aucune.
     */
    public function suggested(): JsonResponse
    {
        abort_if(Plan::query()->exists(), 422, 'Des formules existent déjà.');

        foreach (Plan::suggestions() as $data) {
            Plan::create($data);
        }

        return $this->index()->setStatusCode(201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $required = $plan ? 'sometimes' : 'required';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan)],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'price_monthly' => [$required, 'integer', 'min:0', 'max:100000000'],
            'included_orders' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'overage_per_order' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'max_couriers' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            // Prix par mois d'un livreur en plus de la limite (vide : pas de livreur en plus)
            'extra_courier_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            // Formule « à la livraison » : pourcentage des frais de chaque course (en centièmes de pour cent)
            'pricing' => ['sometimes', Rule::in([Plan::FLAT, Plan::PERCENT])],
            'percent_rate' => ['nullable', 'integer', 'min:1', 'max:10000', Rule::requiredIf(fn () => $request->input('pricing') === Plan::PERCENT)],
            'percent_min' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'percent_max' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000', 'gte:percent_min'],
            'volume_threshold' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'volume_rate' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000', 'required_with:volume_threshold'],
            'cap_amount' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'min_invoice' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'features' => ['sometimes', 'array'],
            'features.*' => ['string', Rule::enum(PlatformFeature::class)],
            // Réglage fin, par clé de fonctionnalité : included, none, ou inherit (le détail suit son module)
            'feature_modes' => ['sometimes', 'array'],
            'feature_modes.*' => ['string', Rule::in([Plan::INCLUDED, Plan::NONE, Plan::INHERIT, Plan::OPTION])],
            // Options payantes, par clé de fonctionnalité : prix par mois (remplace toutes les options de la formule)
            'feature_options' => ['sometimes', 'array'],
            'feature_options.*' => ['integer', 'min:1', 'max:10000000'],
            // Jibiat IA : points par mois (vus par l'entreprise) et plafond de coût réel (repère interne)
            'ai_points' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'ai_cost_cap' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            // Applications à leur nom : incluses, en option (prix par mois) ou non disponibles, pour Android et iPhone
            'apps' => ['sometimes', 'array'],
            'apps.android' => ['sometimes', Rule::in([AppOptions::INCLUDED, AppOptions::OPTION, AppOptions::NONE])],
            'apps.ios' => ['sometimes', Rule::in([AppOptions::INCLUDED, AppOptions::OPTION, AppOptions::NONE])],
            'apps.android_price' => ['nullable', 'integer', 'min:0', 'max:10000000', Rule::requiredIf(fn () => $request->input('apps.android') === AppOptions::OPTION)],
            'apps.ios_price' => ['nullable', 'integer', 'min:0', 'max:10000000', Rule::requiredIf(fn () => $request->input('apps.ios') === AppOptions::OPTION)],
            'is_active' => ['sometimes', 'boolean'],
            // Formule par défaut : attribuée aux nouvelles entreprises, reprise quand une formule payante n'est pas
            // payée (une seule, forcément active)
            'is_default' => ['sometimes', 'boolean', Rule::prohibitedIf(fn () => $request->boolean('is_default') && ! $request->boolean('is_active', $plan?->is_active ?? true))],
            'position' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ], ['is_default.prohibited' => 'La formule par défaut doit rester proposée (active).'], [
            'name' => 'nom',
            'price_monthly' => 'prix mensuel',
            'included_orders' => 'courses incluses',
            'overage_per_order' => 'prix par course en plus',
            'max_couriers' => 'livreurs',
            'extra_courier_price' => 'prix d\'un livreur en plus',
            'features' => 'modules',
            'feature_options.*' => 'prix de l\'option',
            'apps.android_price' => 'prix de l\'option Android',
            'apps.ios_price' => 'prix de l\'option iPhone',
            'percent_rate' => 'pourcentage par course',
            'percent_min' => 'minimum par course',
            'percent_max' => 'maximum par course',
            'volume_threshold' => 'seuil de volume',
            'volume_rate' => 'pourcentage au-delà du seuil',
            'cap_amount' => 'plafond mensuel',
            'min_invoice' => 'montant minimum d\'une facture',
            'ai_points' => 'points d\'IA',
            'ai_cost_cap' => 'plafond de coût de l\'IA',
        ]);

        if (array_key_exists('apps', $data)) {
            $data['apps'] = AppOptions::normalize($data['apps']);
        }
        if (array_key_exists('features', $data)) {
            $data['features'] = array_values(array_unique($data['features']));
        } elseif ($plan === null) {
            $data['features'] = [];
        }

        return $data;
    }

    /** Une seule formule par défaut : cochée sur celle-ci, retirée des autres */
    private function onlyDefault(Plan $plan): void
    {
        if ($plan->is_default) {
            Plan::query()->whereKeyNot($plan->id)->where('is_default', true)->update(['is_default' => false]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function planData(Plan $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'description' => $p->description,
            'price_monthly' => $p->price_monthly,
            'included_orders' => $p->included_orders,
            'overage_per_order' => $p->overage_per_order,
            'max_couriers' => $p->max_couriers,
            'extra_courier_price' => $p->extra_courier_price,
            'pricing' => $p->pricing ?? Plan::FLAT,
            'percent_rate' => $p->percent_rate,
            'percent_min' => (int) $p->percent_min,
            'percent_max' => $p->percent_max,
            'volume_threshold' => $p->volume_threshold,
            'volume_rate' => $p->volume_rate,
            'cap_amount' => $p->cap_amount,
            'min_invoice' => $p->min_invoice,
            'features' => $p->features ?? [],
            'feature_modes' => collect(PlatformFeature::cases())
                ->filter(fn (PlatformFeature $f) => $f->parent() !== null || $f->tier() !== PlatformFeature::MODULE)
                ->mapWithKeys(fn (PlatformFeature $f) => [$f->value => $p->mode($f)])->all(),
            'feature_options' => (object) collect($p->feature_options ?? [])
                ->filter(fn ($price, $key) => ($f = PlatformFeature::tryFrom((string) $key)) !== null && $p->mode($f) === Plan::OPTION)->all(),
            'ai_points' => $p->ai_points,
            'ai_cost_cap' => $p->ai_cost_cap,
            'apps' => AppOptions::normalize($p->apps ?? []),
            'is_active' => $p->is_active,
            'is_default' => (bool) $p->is_default,
            'is_free' => $p->isFree(),
            'position' => $p->position,
            'companies_count' => $p->companies_count,
        ];
    }
}

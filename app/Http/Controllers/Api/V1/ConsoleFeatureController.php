<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\FeatureOverride;
use App\Services\Platform\Features;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Console › Fonctionnalités : le catalogue et son interrupteur général (Propriétaire), et les exceptions par
 * entreprise, offerte ou coupée, avec motif et date de fin (Propriétaire ; le Support offre pour 14 jours au plus).
 */
class ConsoleFeatureController extends Controller
{
    public function __construct(private readonly Features $features) {}

    public function index(): JsonResponse
    {
        $catalogue = $this->features->catalogue();

        return response()->json(['data' => $catalogue['features'], 'meta' => ['companies' => $catalogue['companies']]]);
    }

    /** Interrupteur général : allumée, ou éteinte pour toute la plateforme */
    public function switch(Request $request, PlatformFeature $feature): JsonResponse
    {
        // mode : on (allumée), beta (réservée aux entreprises choisies), off (éteinte pour toutes)
        $data = $request->validate([
            'enabled' => ['required_without:mode', 'boolean'],
            'mode' => ['required_without:enabled', Rule::in(['on', 'beta', 'off'])],
        ]);
        $mode = $data['mode'] ?? ($data['enabled'] ? 'on' : 'off');
        $this->features->switch($feature, $mode !== 'off');
        if (array_key_exists('mode', $data) && $this->features->beta($feature) !== ($mode === 'beta')) {
            $this->features->setBeta($feature, $mode === 'beta');
        }

        return $this->index();
    }

    /** Action groupée : la même décision (offrir, couper, règle normale) pour plusieurs entreprises */
    public function bulk(Request $request, PlatformFeature $feature): JsonResponse
    {
        $data = $request->validate([
            'company_ids' => ['required', 'array', 'min:1', 'max:500'],
            'company_ids.*' => ['integer', 'distinct'],
            'state' => ['nullable', Rule::in([FeatureOverride::ON, FeatureOverride::OFF])],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.now()->subDay()->toDateString()],
            'reason' => ['required_with:state', 'nullable', 'string', 'min:3', 'max:300'],
        ], [], ['company_ids' => 'entreprises', 'until' => 'date de fin', 'reason' => 'motif']);
        $count = $this->features->decideMany($data['company_ids'], $feature, $data['state'] ?? null, $data['until'] ?? null, $data['reason'] ?? null, $request->user());

        return response()->json(['data' => ['companies' => $count]]);
    }

    public function company(Company $company): JsonResponse
    {
        return response()->json(['data' => $this->features->forCompany($company), 'meta' => ['support_max_days' => Features::SUPPORT_MAX_DAYS]]);
    }

    /** Offrir (on), couper (off) ou revenir à la formule (state vide) */
    public function decide(Request $request, Company $company, PlatformFeature $feature): JsonResponse
    {
        $today = now($company->timezone)->toDateString();
        $data = $request->validate([
            'state' => ['nullable', Rule::in([FeatureOverride::ON, FeatureOverride::OFF])],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'reason' => ['required_with:state', 'nullable', 'string', 'min:3', 'max:300'],
        ], ['until.after_or_equal' => 'La date de fin ne peut pas être passée.'], ['until' => 'date de fin', 'reason' => 'motif']);
        $state = $data['state'] ?? null;

        // Support : seulement offrir, pour une durée courte ; le reste revient au Propriétaire
        if (! $request->user()->hasRole(Role::SuperAdmin->value)) {
            $limit = now($company->timezone)->addDays(Features::SUPPORT_MAX_DAYS)->toDateString();
            if ($state !== FeatureOverride::ON || ($data['until'] ?? null) === null || $data['until'] > $limit) {
                throw ValidationException::withMessages(['until' => 'Le Support peut offrir une fonctionnalité pour '.Features::SUPPORT_MAX_DAYS.' jours au plus. Au-delà, ou pour couper : le Propriétaire.']);
            }
        }
        $this->features->decide($company, $feature, $state, $data['until'] ?? null, $data['reason'] ?? null, $request->user());

        return $this->company($company);
    }
}

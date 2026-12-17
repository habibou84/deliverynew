<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreCompanyRequest;
use App\Http\Requests\V1\UpdateCompanyRequest;
use App\Http\Resources\V1\CompanyResource;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\CompanyProvisioner;
use App\Services\Platform\DeliveryBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CompanyController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Company::class);

        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $companies = Company::query()
            ->withCount('users')
            ->when($request->filled('search'), fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($request->string('search')).'%']))
            ->orderBy('name')
            ->paginate(min(max($request->integer('per_page', 20), 1), 500));

        return CompanyResource::collection($companies);
    }

    public function store(StoreCompanyRequest $request, CompanyProvisioner $provisioner): JsonResponse
    {
        $data = $request->validated();

        $company = DB::transaction(function () use ($data, $provisioner) {
            $company = Company::create([
                // Champs laissés vides : valeurs par défaut (fuseau Africa/Abidjan…)
                ...collect($data)->except('admin')->reject(fn ($v) => $v === null)->all(),
                'slug' => $data['slug'] ?? Company::freeSlug($data['name']),
                // Avec une formule payante : essai gratuit, sauf date choisie (rien à offrir sur une formule gratuite)
                'trial_ends_at' => $data['trial_ends_at'] ?? (isset($data['plan_id']) && config('platform.trial_days') > 0 && ! Plan::find($data['plan_id'])?->isFree()
                    ? now()->addDays((int) config('platform.trial_days'))->toDateString()
                    : null),
            ]);

            $provisioner->provision($company);
            // Créée sans formule quand les nouvelles entreprises sont à la course livrée : ce mode, avec les courses
            // de bienvenue (avec une formule : abonnement)
            if ($company->plan_id === null && DeliveryBilling::defaultMode() === DeliveryBilling::DELIVERY) {
                app(DeliveryBilling::class)->switch($company, DeliveryBilling::DELIVERY);
            }

            if (! empty($data['admin'])) {
                User::create([
                    'company_id' => $company->id,
                    'name' => $data['admin']['name'],
                    'phone' => $data['admin']['phone'],
                    'email' => $data['admin']['email'] ?? null,
                    'password' => $data['admin']['password'],
                ])->assignRole(Role::Admin->value);
            }

            return $company;
        });

        return CompanyResource::make($company->loadCount('users'))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Company $company): CompanyResource
    {
        Gate::authorize('view', $company);

        return CompanyResource::make($company->loadCount('users'));
    }

    public function update(UpdateCompanyRequest $request, Company $company): CompanyResource
    {
        $data = $request->validated();
        // Critères du conseil de la journée : les champs envoyés complètent ceux déjà réglés
        if (isset($data['day_advice'])) {
            $data['day_advice'] = [...$company->dayAdvice(), ...$data['day_advice']];
        }
        // Une formule attribuée, ou l'illimité : l'entreprise n'a plus à choisir ; plus de formule : plus de début de formule
        if (array_key_exists('plan_id', $data)) {
            $data['must_choose_plan'] = $data['plan_id'] === null && (bool) ($data['must_choose_plan'] ?? false);
            // Formule attribuée à une entreprise qui n'en avait pas : facturée à partir d'aujourd'hui, pas depuis le
            // début de la période. Changement de formule : la date de départ reste. Formule retirée : plus de date
            if ($data['plan_id'] === null) {
                $data['plan_started_at'] = null;
            } elseif ($company->plan_id === null) {
                $data['plan_started_at'] = now($company->timezone)->toDateString();
            }
        } else {
            unset($data['must_choose_plan']);
        }
        $company->update($data);

        return CompanyResource::make($company->loadCount('users'));
    }
}

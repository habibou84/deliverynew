<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyStatus;
use App\Enums\PlatformFeature;
use App\Enums\PlatformTemplate;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\SupportSession;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Notifications\SupportSessionOpened;
use App\Services\Onboarding\SetupGuide;
use App\Services\Platform\Billing;
use App\Services\Platform\CompanySignup;
use App\Services\Platform\DeliveryBilling;
use App\Services\Platform\Features;
use App\Services\Platform\PlatformWhatsApp;
use App\Services\Platform\Subscription;
use App\Services\Premium\PremiumCards;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Console du super administrateur : les entreprises de la plateforme, leur activité,
 * et l'ouverture tracée de leur espace pour l'assistance. La création et la
 * modification passent par /companies.
 */
class ConsoleController extends Controller
{
    public function companies(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CompanyStatus::class)],
            'source' => ['nullable', Rule::in([CompanySignup::SOURCE])],
            // Formule : son identifiant, « none » (sans formule) ou « per_delivery » (à la course livrée)
            'plan' => ['nullable', 'string', 'max:20'],
            'feature' => ['nullable', Rule::enum(PlatformFeature::class)],
            'has' => ['nullable', 'boolean'],
        ]);

        $companies = $this->withActivity(Company::query()->with('plan'))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($request->string('search')).'%'])
                ->orWhere('slug', 'like', '%'.mb_strtolower($request->string('search')).'%')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->string('source')))
            ->when($request->input('plan') === 'per_delivery', fn ($q) => $q->where('billing_mode', DeliveryBilling::DELIVERY))
            ->when($request->input('plan') === 'none', fn ($q) => $q->whereNull('plan_id')->where('billing_mode', '!=', DeliveryBilling::DELIVERY))
            ->when(ctype_digit((string) $request->input('plan')), fn ($q) => $q->where('plan_id', (int) $request->input('plan'))->where('billing_mode', '!=', DeliveryBilling::DELIVERY))
            ->orderBy('name')
            ->get();
        // Fonctionnalité : celles qui y ont droit aujourd'hui (ou, avec has=0, celles qui ne l'ont pas)
        if ($feature = PlatformFeature::tryFrom((string) $request->input('feature'))) {
            app(Features::class)->prime();
            $companies = $companies->filter(fn (Company $c) => $c->hasFeature($feature) === $request->boolean('has', true))->values();
        }

        $all = Company::query();

        return response()->json([
            'data' => $companies->map(fn (Company $c) => [...$this->companyData($c), 'setup' => $this->setupSummary($c)])->values(),
            'meta' => [
                'domain' => Tenancy::enabled() ? Tenancy::domain() : null,
                'reserved_subdomains' => config('platform.reserved_subdomains'),
                'plans' => Plan::query()->orderBy('position')->get(['id', 'name'])->map(fn (Plan $p) => ['id' => $p->id, 'name' => $p->name])->all(),
                'features' => array_map(fn (PlatformFeature $f) => ['key' => $f->value, 'label' => $f->label(), 'parent' => $f->parent()?->value], PlatformFeature::cases()),
                'totals' => [
                    'companies' => (clone $all)->count(),
                    'active' => (clone $all)->where('status', CompanyStatus::Active->value)->count(),
                    'orders_month' => (int) $companies->sum('orders_month_count'),
                    'on_trial' => $companies->filter(fn (Company $c) => $c->onTrial())->count(),
                    'signups_month' => (clone $all)->where('source', CompanySignup::SOURCE)->where('created_at', '>=', now()->startOfMonth())->count(),
                ],
            ],
        ]);
    }

    /** Console › Assistance : dernières ouvertures d'espace, toutes entreprises confondues */
    public function supportSessions(): JsonResponse
    {
        $sessions = SupportSession::query()->with(['opener:id,name', 'user:id,name', 'company:id,name'])->latest('id')->limit(100)->get();

        return response()->json(['data' => $sessions->map(fn (SupportSession $s) => [
            'id' => $s->id,
            'company' => $s->company ? ['id' => $s->company->id, 'name' => $s->company->name] : null,
            'opened_by' => $s->opener?->name,
            'user' => $s->user?->name,
            'reason' => $s->reason,
            'created_at' => $s->created_at,
            'expires_at' => $s->expires_at,
            'open' => $s->expires_at->isFuture(),
        ])->values()]);
    }

    /**
     * @return array{done: int, total: int, ready: bool, alerts: int}
     */
    private function setupSummary(Company $company): array
    {
        $guide = app(SetupGuide::class)->for($company);

        return [...$guide['essentials'], 'ready' => $guide['ready'], 'alerts' => count(array_filter($guide['health'], fn ($h) => $h['level'] === 'alert'))];
    }

    /**
     * Rythme de facturation de l'entreprise (au mois ou à la semaine), à partir du lundi suivant.
     */
    public function billingCycle(Request $request, Company $company, Billing $billing, Subscription $subscription): JsonResponse
    {
        $data = $request->validate(['billing_cycle' => ['required', 'in:monthly,weekly']], [], ['billing_cycle' => 'rythme de facturation']);
        $billing->setCycle($company, $data['billing_cycle']);

        return $this->show($company->fresh(), $subscription);
    }

    /**
     * Mode de facturation de l'entreprise, à partir d'aujourd'hui : abonnement (formule) ou à la course livrée
     * (travail manuel gratuit, Pro en packs de courses). Réversible.
     */
    public function billingMode(Request $request, Company $company, DeliveryBilling $delivery, Subscription $subscription): JsonResponse
    {
        $data = $request->validate(['billing_mode' => ['required', 'in:'.implode(',', DeliveryBilling::MODES)]], [], ['billing_mode' => 'mode de facturation']);
        $delivery->switch($company, $data['billing_mode']);

        return $this->show($company->fresh(), $subscription);
    }

    /**
     * Courses Pro offertes à l'entreprise par l'équipe (geste commercial), avec autant d'actions Jibiat IA.
     */
    public function grantPro(Request $request, Company $company, DeliveryBilling $delivery, Subscription $subscription): JsonResponse
    {
        abort_unless($company->isPerDelivery(), 422, 'Cette entreprise n\'est pas facturée à la course livrée.');
        $data = $request->validate(['deliveries' => ['required', 'integer', 'min:1', 'max:100000']], [], ['deliveries' => 'courses']);
        $delivery->credit($company, (int) $data['deliveries']);

        return $this->show($company->fresh(), $subscription);
    }

    /**
     * Connexion WhatsApp par QR code (non officielle) autorisée ou non pour l'entreprise. Éteinte : la carte disparaît
     * de sa page WhatsApp et le numéro déjà relié par QR code est déconnecté.
     */
    public function whatsappQr(Request $request, Company $company, Subscription $subscription): JsonResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        // Même décision que dans l'onglet Fonctionnalités ; le numéro relié par QR code est déconnecté à l'arrêt
        app(Features::class)->decide($company, PlatformFeature::WhatsAppQr, $data['enabled'] ? FeatureOverride::ON : null, null,
            'Autorisée depuis la fiche de l\'entreprise', $request->user());

        return $this->show($company->fresh(), $subscription);
    }

    public function show(Company $company, Subscription $subscription): JsonResponse
    {
        $company = $this->withActivity(Company::query()->with('plan'))->findOrFail($company->id);
        $qr = WhatsAppAccount::forCompanyId($company->id);
        $qr = $qr?->isQr() ? $qr : null;

        return response()->json(['data' => [
            ...$this->companyData($company),
            'phone' => $company->phone,
            'email' => $company->email,
            'address' => $company->address,
            'timezone' => $company->timezone,
            'domain' => Tenancy::enabled() ? Tenancy::domain() : null,
            'subscription' => $subscription->summary($company),
            // Mise en route de l'entreprise : étapes et bilan de santé (accompagnement au démarrage)
            'setup' => app(SetupGuide::class)->for($company),
            'billing' => app(Billing::class)->state($company),
            // Connexion WhatsApp par QR code : autorisée par la console, et numéro relié de cette façon
            'whatsapp_qr' => [
                'enabled' => $company->hasFeature(PlatformFeature::WhatsAppQr),
                'status' => $qr?->status,
                'phone' => $qr?->display_phone,
            ],
            // Cartes Membre Premium Jibiat Marchand : nombre propre à l'entreprise (null : celui de la console)
            'premium' => [
                'quota' => $company->premium_quota,
                'effective_quota' => app(PremiumCards::class)->quota($company),
                'used' => app(PremiumCards::class)->used($company),
                'auto' => (bool) $company->premium_auto,
            ],
            'invoices' => PlatformInvoice::query()->where('company_id', $company->id)->orderByDesc('period')->limit(24)->get()
                ->map(fn (PlatformInvoice $i) => ConsoleBillingController::invoiceData($i))->values(),
            // Comptes de l'équipe qui peuvent servir à l'assistance
            'staff' => User::query()->where('company_id', $company->id)->whereNull('merchant_id')
                ->whereHas('roles', fn ($q) => $q->whereIn('name', [Role::Admin->value, Role::Dispatcher->value, Role::Cashier->value, Role::HubAgent->value]))
                ->with('roles')->orderBy('name')->get()
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'phone' => $u->phone, 'role' => $u->roles->first()?->name, 'status' => $u->status]),
            'support_sessions' => SupportSession::query()->where('company_id', $company->id)->with(['opener', 'user'])->latest('id')->limit(20)->get()
                ->map(fn (SupportSession $s) => [
                    'id' => $s->id,
                    'opened_by' => $s->opener?->name,
                    'user' => $s->user?->name,
                    'reason' => $s->reason,
                    'created_at' => $s->created_at,
                    'expires_at' => $s->expires_at,
                    'open' => $s->expires_at->isFuture(),
                ]),
        ]]);
    }

    /**
     * L'entreprise est prévenue : cloche de ses administrateurs et WhatsApp depuis le numéro de Jibiat.
     */
    private function announceSupport(Company $company, SupportSession $session, string $by): void
    {
        $admins = User::query()->where('company_id', $company->id)->where('status', 'active')->role(Role::Admin->value)->get();
        try {
            Notification::send($admins, new SupportSessionOpened($session, $by));
        } catch (Throwable $e) {
            report($e);
        }
        $until = $session->expires_at->timezone($company->timezone ?: config('app.timezone'))->format('H:i');
        $text = "Jibiat · L'assistance Jibiat a ouvert l'espace de {$company->name}.\nPar : {$by}, jusqu'à {$until}\nMotif : {$session->reason}\nDétail : Réglages › Accès de l'assistance.";
        foreach ($admins->pluck('phone')->filter()->unique() as $phone) {
            try {
                app(PlatformWhatsApp::class)->notify($phone, $text, PlatformTemplate::SupportAccess, [$company->name, $by, $until, (string) $session->reason]);
            } catch (Throwable) {
                // WhatsApp de Jibiat non relié : la cloche suffit
            }
        }
    }

    /**
     * Ferme une session d'assistance avant l'heure : son jeton ne marche plus.
     */
    public function closeSupportSession(Company $company, SupportSession $session): JsonResponse
    {
        abort_unless($session->company_id === $company->id, 404);
        User::query()->find($session->user_id)?->tokens()
            ->where('name', SupportSession::TOKEN_PREFIX.$session->opened_by)
            ->where('expires_at', '>', now())->delete();
        if ($session->expires_at->isFuture()) {
            $session->forceFill(['expires_at' => now()])->save();
        }

        return response()->json(['data' => ['id' => $session->id, 'open' => false]]);
    }

    /**
     * Ouvre l'espace de l'entreprise avec le compte d'un membre de son équipe (un
     * administrateur par défaut), pour une heure. L'ouverture est tracée.
     */
    public function supportSession(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $company->id)->whereNull('merchant_id')],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [], ['user_id' => 'compte', 'reason' => 'motif']);

        if (! $company->isActive()) {
            throw ValidationException::withMessages(['company' => 'Réactivez l\'entreprise pour ouvrir son espace.']);
        }

        $user = isset($data['user_id'])
            ? User::query()->find($data['user_id'])
            : User::query()->where('company_id', $company->id)->where('status', 'active')->role(Role::Admin->value)->orderBy('id')->first();

        if ($user === null || ! $user->isActive() || $user->hasRole(Role::Courier->value)) {
            throw ValidationException::withMessages(['user_id' => 'Aucun compte actif de l\'équipe à utiliser.']);
        }

        $expires = now()->addMinutes(SupportSession::MINUTES);
        $token = $user->createToken(SupportSession::TOKEN_PREFIX.$request->user()->id, ['*'], $expires)->plainTextToken;

        $session = SupportSession::create([
            'company_id' => $company->id,
            'opened_by' => $request->user()->id,
            'user_id' => $user->id,
            'reason' => $data['reason'],
            'ip' => $request->ip(),
            'expires_at' => $expires,
        ]);
        $this->announceSupport($company, $session, $request->user()->name);

        return response()->json(['data' => [
            // Le jeton est dans le fragment (#) : il n'est jamais envoyé au serveur ni journalisé
            'url' => $company->url('/admin#support='.$token),
            'user' => ['id' => $user->id, 'name' => $user->name],
            'expires_at' => $expires,
        ]], 201);
    }

    private function withActivity($query)
    {
        return $query->withCount([
            'merchants',
            'couriers',
            'orders as orders_total_count',
            'orders as orders_month_count' => fn ($q) => $q->where('created_at', '>=', now()->startOfMonth()),
        ])->withMax('orders as last_order_at', 'created_at');
    }

    /**
     * @return array<string, mixed>
     */
    private function companyData(Company $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'slug' => $c->slug,
            'url' => $c->url(),
            // Domaine personnalisé (le serveur doit le connaître : voir docs/PLATEFORME.md)
            'custom_domain' => $c->custom_domain,
            'custom_domain_status' => $c->custom_domain_status,
            'status' => $c->status,
            'merchants_count' => $c->merchants_count,
            'couriers_count' => $c->couriers_count,
            'orders_total_count' => $c->orders_total_count,
            'orders_month_count' => $c->orders_month_count,
            'last_order_at' => $c->last_order_at,
            'plan' => $c->plan ? ['id' => $c->plan->id, 'name' => $c->plan->name] : null,
            'must_choose_plan' => $c->awaitsPlan(),
            'billing_mode' => $c->billing_mode ?: DeliveryBilling::SUBSCRIPTION,
            'pro_credits' => (int) $c->pro_credits,
            'trial_ends_at' => $c->trial_ends_at?->toDateString(),
            'on_trial' => $c->onTrial(),
            // Inscrite seule en ligne (null : créée dans la console)
            'source' => $c->source,
            'created_at' => $c->created_at,
        ];
    }
}

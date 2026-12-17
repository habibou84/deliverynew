<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlatformFeature;
use App\Http\Controllers\Controller;
use App\Models\PlatformInvoice;
use App\Models\PlatformPayment;
use App\Models\PlatformSetting;
use App\Services\Platform\Billing;
use App\Services\Platform\BillingSettings;
use App\Services\Platform\CompanySignup;
use App\Services\Platform\DeliveryBilling;
use App\Services\Platform\Features;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Console du super administrateur : factures des entreprises, paiements, revenus, réglages.
 */
class ConsoleBillingController extends Controller
{
    public function __construct(private readonly Billing $billing) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in([PlatformInvoice::OPEN, PlatformInvoice::PAID, PlatformInvoice::VOID, PlatformInvoice::CARRIED, 'overdue'])],
            'company_id' => ['nullable', 'integer'],
            'period' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $invoices = PlatformInvoice::query()->with('company:id,name,slug')
            ->when($request->string('status')->toString() === 'overdue', fn ($q) => $q->unpaid()->where('due_at', '<', now()->toDateString()))
            ->when(in_array($request->input('status'), [PlatformInvoice::OPEN, PlatformInvoice::PAID, PlatformInvoice::VOID, PlatformInvoice::CARRIED], true), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->when($request->filled('period'), fn ($q) => $q->where(fn ($q) => $q->where('period', $request->string('period'))
                // Périodes glissantes (AAAA-MM-JJ) commencées dans ce mois
                ->orWhere('period', 'like', $request->string('period').'-%')))
            ->orderByDesc('period')->orderByDesc('id')
            ->limit(300)->get();

        return response()->json([
            'data' => $invoices->map(fn (PlatformInvoice $i) => self::invoiceData($i))->values(),
            'meta' => [
                'totals' => $this->billing->totals(now()->format('Y-m')),
                'methods' => PlatformPayment::METHODS,
                'previous_period' => now()->subMonthNoOverflow()->format('Y-m'),
            ],
        ]);
    }

    public function show(PlatformInvoice $invoice): JsonResponse
    {
        return response()->json(['data' => [
            ...self::invoiceData($invoice->load(['company', 'payments.recorder']), withPayments: true),
            ...self::documentSettings(),
        ]]);
    }

    /**
     * Factures d'un mois (rattrapage ou essai) ; celles déjà faites ne changent pas.
     */
    public function generate(Request $request): JsonResponse
    {
        // Mois (AAAA-MM) ou semaine (AAAA-Wss) déjà commencés
        $data = $request->validate(['period' => ['required', 'regex:/^\d{4}-((0[1-9]|1[0-2])|W(0[1-9]|[1-4]\d|5[0-3]))$/', function (string $attribute, mixed $value, \Closure $fail) {
            $current = str_contains((string) $value, 'W') ? now()->isoFormat('GGGG-[W]WW') : now()->format('Y-m');
            if ((string) $value > $current) {
                $fail('Cette période n\'a pas encore commencé.');
            }
        }]], [], ['period' => 'période']);

        $created = $this->billing->generate($data['period']);

        return response()->json(['data' => ['created' => $created->count()]], 201);
    }

    public function pay(Request $request, PlatformInvoice $invoice): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(array_keys(PlatformPayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['amount' => 'montant', 'method' => 'moyen de paiement', 'paid_on' => 'date du paiement']);

        $this->billing->recordPayment($invoice, $data, $request->user());

        return $this->show($invoice->refresh())->setStatusCode(201);
    }

    public function void(Request $request, PlatformInvoice $invoice): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->billing->void($invoice, $data['reason'] ?? null);

        return $this->show($invoice->refresh());
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => [
            ...self::documentSettings(),
            // Inscription des entreprises en libre-service (ouverte par défaut)
            'company_signup' => CompanySignup::enabledInConsole(),
            // Reprise de l'ancienne application encore ouverte (interrupteur général de la fonctionnalité) : ses menus restent visibles
            'legacy_enabled' => app(Features::class)->enabled(PlatformFeature::Legacy),
            // Prépayé : bandeau, délai de grâce, préavis de la facture d'avance, pack de courses
            'prepaid' => BillingSettings::all(),
            // À la course livrée : mode des nouvelles entreprises, courses offertes, alerte de solde bas, packs
            'delivery' => DeliveryBilling::settings(),
        ]]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'invoice_issuer' => ['nullable', 'string', 'max:1000'],
            'company_signup' => ['sometimes', 'boolean'],
            'legacy_enabled' => ['sometimes', 'boolean'],
            'prepaid' => ['sometimes', 'array'],
            ...collect(BillingSettings::LIMITS)->mapWithKeys(fn (array $l, string $key) => ["prepaid.{$key}" => ['sometimes', 'integer', "min:{$l[0]}", "max:{$l[1]}"]])->all(),
            'delivery' => ['sometimes', 'array'],
            'delivery.default_mode' => ['sometimes', 'in:'.implode(',', DeliveryBilling::MODES)],
            'delivery.welcome' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'delivery.low' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'delivery.packs' => ['sometimes', 'array', 'min:1', 'max:'.DeliveryBilling::MAX_PACKS],
            'delivery.packs.*.deliveries' => ['required', 'integer', 'min:1', 'max:1000000', 'distinct'],
            'delivery.packs.*.price' => ['required', 'integer', 'min:1', 'max:100000000'],
        ], [], [
            'delivery.default_mode' => 'mode de facturation', 'delivery.welcome' => 'courses offertes', 'delivery.low' => 'alerte de solde bas',
            'delivery.packs' => 'packs', 'delivery.packs.*.deliveries' => 'courses du pack', 'delivery.packs.*.price' => 'prix du pack',
            'payment_instructions' => 'instructions de paiement', 'invoice_issuer' => 'émetteur des factures', 'company_signup' => 'inscription en ligne',
            'prepaid.warning_days' => 'bandeau d\'alerte', 'prepaid.grace_days' => 'délai de grâce', 'prepaid.notice_days' => 'préavis (mois)',
            'prepaid.weekly_notice_days' => 'préavis (semaine)', 'prepaid.orders_pack' => 'pack de courses',
        ]);

        if (isset($data['delivery'])) {
            DeliveryBilling::updateSettings($data['delivery']);
        }
        if (isset($data['prepaid'])) {
            BillingSettings::update($data['prepaid']);
        }
        if (array_key_exists('company_signup', $data)) {
            PlatformSetting::put('company_signup', $data['company_signup'] ? '1' : '0');
        }
        if (array_key_exists('legacy_enabled', $data)) {
            app(Features::class)->switch(PlatformFeature::Legacy, (bool) $data['legacy_enabled']);
        }

        foreach (['payment_instructions', 'invoice_issuer'] as $key) {
            if (array_key_exists($key, $data)) {
                PlatformSetting::put($key, $data[$key]);
            }
        }

        return $this->settings();
    }

    /**
     * Mentions des factures : émetteur (nom, adresse, contacts) et moyens de paiement.
     *
     * @return array{payment_instructions: ?string, invoice_issuer: ?string}
     */
    public static function documentSettings(): array
    {
        return [
            'payment_instructions' => PlatformSetting::get('payment_instructions'),
            'invoice_issuer' => PlatformSetting::get('invoice_issuer'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function invoiceData(PlatformInvoice $i, bool $withPayments = false): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number,
            'company' => $i->relationLoaded('company') && $i->company ? ['id' => $i->company->id, 'name' => $i->company->name, 'slug' => $i->company->slug] : null,
            'period' => $i->period,
            'cycle' => $i->cycle,
            'period_label' => $i->periodLabel(),
            // Abonnement (payé d'avance ou après coup) ou achat (livreur en plus, pack de courses, pack de points IA)
            'kind' => $i->kind ?? PlatformInvoice::SUBSCRIPTION,
            'prepaid' => (bool) $i->prepaid,
            'purchase' => $i->purchase,
            'period_start' => $i->period_start->toDateString(),
            'period_end' => $i->period_end->toDateString(),
            'plan_name' => $i->plan_name,
            'base_amount' => $i->base_amount,
            'included_orders' => $i->included_orders,
            'orders_count' => $i->orders_count,
            'overage_orders' => $i->overage_orders,
            'overage_per_order' => $i->overage_per_order,
            'overage_amount' => $i->overage_amount,
            // Formule à la livraison : pourcentage des frais des courses, plafond atteint ; petites factures reportées
            'pricing' => $i->pricing ?? 'flat',
            'deliveries_amount' => (int) $i->deliveries_amount,
            'cap_applied' => (bool) $i->cap_applied,
            'carried_amount' => (int) $i->carried_amount,
            // Livreurs en plus de la formule : jours de livreurs au-delà de la limite, prix du mois d'un livreur
            'extra_courier_days' => (int) $i->extra_courier_days,
            'extra_courier_price' => (int) $i->extra_courier_price,
            'extra_couriers_amount' => (int) $i->extra_couriers_amount,
            // Cartes Membre Premium Jibiat Marchand payées par l'entreprise
            'premium_cards_count' => (int) $i->premium_cards_count,
            'premium_cards_amount' => (int) $i->premium_cards_amount,
            'app_options_amount' => (int) $i->app_options_amount,
            'app_options' => $i->app_options ?? [],
            'ai_amount' => (int) $i->ai_amount,
            'ai_lines' => $i->ai_lines ?? [],
            'live_lines' => $i->live_lines ?? [],
            'carried_into' => $i->carried_into_id ? $i->carriedInto?->number : null,
            'total' => $i->total,
            'amount_paid' => $i->amount_paid,
            'balance' => $i->balance(),
            'status' => $i->status,
            'days_late' => $i->relationLoaded('company') ? $i->daysLate() : null,
            'issued_at' => $i->issued_at->toDateString(),
            'due_at' => $i->due_at->toDateString(),
            'paid_at' => $i->paid_at,
            'notes' => $i->notes,
            'payments' => $withPayments ? $i->payments->map(fn (PlatformPayment $p) => [
                'id' => $p->id,
                'amount' => $p->amount,
                'method' => $p->method,
                'method_label' => PlatformPayment::METHODS[$p->method] ?? $p->method,
                'reference' => $p->reference,
                'paid_on' => $p->paid_on->toDateString(),
                'recorded_by' => $p->recorder?->name,
                'notes' => $p->notes,
            ])->values() : null,
        ];
    }
}

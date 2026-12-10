<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlatformFeature;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\PlatformSetting;
use App\Models\PlatformWavePayment;
use App\Rules\PhoneNumber as PhoneRule;
use App\Services\Platform\AppOptions;
use App\Services\Platform\Billing;
use App\Services\Platform\BillingSettings;
use App\Services\Platform\DeliveryBilling;
use App\Services\Platform\Subscription;
use App\Services\Platform\WavePayments;
use App\Services\Platform\WaveSettings;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * « Mon abonnement » : formule, essai, consommation du mois, factures et paiement.
 */
class SubscriptionController extends Controller
{
    public function show(Request $request, Subscription $subscription, Billing $billing, WaveSettings $wave): JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 404, 'Aucune entreprise.');

        return response()->json(['data' => [
            ...$subscription->summary($company),
            'billing' => $billing->state($company),
            'payment_instructions' => PlatformSetting::get('payment_instructions'),
            // Formule à choisir : celles proposées, avec leurs conditions
            'plan_offers' => $company->awaitsPlan() ? Plan::query()->where('is_active', true)->orderBy('position')->orderBy('price_monthly')->get()
                ->map(fn (Plan $p) => ['id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'pricing' => $p->pricing ?: Plan::FLAT,
                    'price_monthly' => $p->price_monthly, 'included_orders' => $p->included_orders, 'overage_per_order' => $p->overage_per_order,
                    'max_couriers' => $p->max_couriers, 'percent_rate' => $p->percent_rate])->values() : null,
            // Paiement par le lien marchand Wave (QR code pour payer depuis un ordinateur)
            'wave' => $wave->enabled() ? ['qr_url' => $wave->qrUrl()] : null,
            // Paiements Wave annoncés et pas encore vérifiés, par facture
            'wave_pending' => PlatformWavePayment::query()->where('company_id', $company->id)->where('status', PlatformWavePayment::PENDING)
                ->get()->map(fn (PlatformWavePayment $p) => self::wavePayment($p, $wave))->values(),
            // Tout prépayé : achats possibles, courses de la période (formule + packs), livreurs en plus achetés
            'prepaid' => [
                'purchases' => $billing->purchaseOptions($company),
                'quota' => $billing->orderQuota($company),
                'extra_couriers' => (int) $company->extra_couriers,
                'grace_days' => BillingSettings::get('grace_days'),
            ],
            'invoices' => PlatformInvoice::query()->where('company_id', $company->id)->where('status', '!=', PlatformInvoice::VOID)
                ->orderByDesc('issued_at')->orderByDesc('id')->limit(24)->get()
                ->map(fn (PlatformInvoice $i) => ConsoleBillingController::invoiceData($i))->values(),
        ]]);
    }

    /**
     * Achat payé tout de suite (livreur en plus, pack de courses, pack de points IA) : facture à payer par Wave.
     */
    public function purchase(Request $request, Billing $billing): JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 404, 'Aucune entreprise.');
        $data = $request->validate([
            'kind' => ['required', 'in:'.implode(',', PlatformInvoice::PURCHASES)],
            // Taille du pack, quand l'achat en propose plusieurs (courses Pro)
            'quantity' => ['nullable', 'integer', 'min:1'],
        ], [], ['kind' => 'achat', 'quantity' => 'quantité']);
        $invoice = $billing->purchase($company, $data['kind'], isset($data['quantity']) ? (int) $data['quantity'] : null);

        return response()->json(['data' => ConsoleBillingController::invoiceData($invoice)], 201);
    }

    /**
     * Facturation à la course livrée : Pro allumé ou éteint par l'entreprise. Éteint : plus aucune course n'est
     * comptée et les modules du Pro s'arrêtent ; le solde est gardé.
     */
    public function updatePro(Request $request, DeliveryBilling $delivery, Subscription $subscription): JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null || ! $company->isPerDelivery(), 404, 'Votre entreprise n\'est pas facturée à la course livrée.');
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $delivery->setEnabled($company, (bool) $data['enabled']);

        return response()->json(['data' => $subscription->summary($company->fresh())]);
    }

    /** Message de présentation de l'offre gratuite et du Pro : vu, il ne s'affiche plus à cette personne */
    public function proIntroSeen(Request $request): JsonResponse
    {
        $request->user()->forceFill(['pro_intro_seen_at' => now()])->save();

        return response()->json(['data' => ['seen' => true]]);
    }

    /** Achat pas encore payé, annulé */
    public function cancelPurchase(Request $request, PlatformInvoice $invoice, Billing $billing): JsonResponse
    {
        abort_unless($invoice->company_id === $request->user()->company_id, 404, 'Facture introuvable.');
        $billing->cancelPurchase($invoice);

        return response()->json(['data' => ['cancelled' => true]]);
    }

    /**
     * Option « Applications à votre nom » demandée à Jibiat (Android ; iPhone bientôt).
     */
    public function requestApps(Request $request, AppOptions $options, Subscription $subscription, string $platform): JsonResponse
    {
        $feature = PlatformFeature::tryFrom($platform);
        abort_unless($feature !== null || in_array($platform, AppOptions::PLATFORMS, true), 404);
        $company = $request->user()->company;
        abort_if($company === null, 404, 'Aucune entreprise.');
        $options->request($company, $request->user(), $platform);

        return response()->json(['data' => $options->state($company), 'options' => $options->featureState($company), 'message' => 'Demande envoyée à Jibiat : vous serez prévenu dès qu\'elle est validée.'], 201);
    }

    /**
     * Option arrêtée (ou demande retirée) : plus facturée à partir de demain ; l'application déjà installée continue
     * de marcher, sans nouvelle version.
     */
    public function stopApps(Request $request, AppOptions $options, string $platform): JsonResponse
    {
        abort_unless(PlatformFeature::tryFrom($platform) !== null || in_array($platform, AppOptions::PLATFORMS, true), 404);
        $company = $request->user()->company;
        $option = $company ? $options->current($company, $platform) : null;
        abort_if($option === null, 404, 'Aucune option en cours.');
        $options->stop($option, $request->user());

        return response()->json(['data' => $options->state($company), 'options' => $options->featureState($company)]);
    }

    /**
     * Facture de l'entreprise (version imprimable).
     */
    public function invoice(Request $request, PlatformInvoice $invoice): JsonResponse
    {
        abort_unless($invoice->company_id === $request->user()->company_id, 404, 'Facture introuvable.');

        return response()->json(['data' => [
            ...ConsoleBillingController::invoiceData($invoice->load(['company', 'payments.recorder']), withPayments: true),
            ...ConsoleBillingController::documentSettings(),
        ]]);
    }

    /**
     * Rythme de facturation : au mois ou à la semaine, à partir du lundi suivant.
     */
    public function updateCycle(Request $request, Billing $billing, Subscription $subscription): JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 404, 'Aucune entreprise.');
        $data = $request->validate(['billing_cycle' => ['required', 'in:monthly,weekly']], [], ['billing_cycle' => 'rythme de facturation']);
        $billing->setCycle($company, $data['billing_cycle']);

        return response()->json(['data' => $subscription->summary($company->fresh())]);
    }

    /**
     * L'entreprise sans formule choisit la sienne : le reste de la période en cours est à payer tout de suite.
     */
    public function choosePlan(Request $request, Billing $billing): JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 404, 'Aucune entreprise.');
        $data = $request->validate(['plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)]], [], ['plan_id' => 'formule']);
        $invoice = $billing->choosePlan($company, Plan::findOrFail($data['plan_id']));

        return response()->json(['data' => ['invoice' => $invoice ? ConsoleBillingController::invoiceData($invoice) : null]], 201);
    }

    /**
     * « Payer avec Wave » : le paiement est annoncé (le validateur est prévenu), puis le lien et le QR code s'affichent.
     */
    public function waveStart(Request $request, PlatformInvoice $invoice, WavePayments $payments, WaveSettings $wave): JsonResponse
    {
        abort_unless($invoice->company_id === $request->user()->company_id, 404, 'Facture introuvable.');
        $data = $request->validate(['payer_phone' => ['required', new PhoneRule]], [], ['payer_phone' => 'numéro Wave']);

        $payment = $payments->start($invoice, $request->user(), PhoneNumber::display(PhoneNumber::normalize($data['payer_phone'])));

        return response()->json(['data' => self::wavePayment($payment, $wave)], 201);
    }

    /**
     * Paiements Wave annoncés depuis deux jours et leur état : l'écran les relit pour se mettre à jour seul dès que
     * le paiement est validé.
     */
    public function wavePayments(Request $request): JsonResponse
    {
        abort_if($request->user()->company_id === null, 404, 'Aucune entreprise.');
        $payments = PlatformWavePayment::query()->where('company_id', $request->user()->company_id)->where('created_at', '>=', now()->subDays(2))
            ->latest('id')->limit(20)->get(['id', 'platform_invoice_id', 'status']);

        return response()->json(['data' => $payments->map(fn (PlatformWavePayment $p) => ['id' => $p->id, 'invoice_id' => $p->platform_invoice_id, 'status' => $p->status])->values()]);
    }

    /**
     * « J'ai payé » : le validateur est prévenu une seconde fois.
     */
    public function waveClaim(Request $request, PlatformWavePayment $payment, WavePayments $payments, WaveSettings $wave): JsonResponse
    {
        abort_unless($payment->company_id === $request->user()->company_id, 404, 'Paiement introuvable.');

        return response()->json(['data' => self::wavePayment($payments->claim($payment), $wave)]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function wavePayment(PlatformWavePayment $p, WaveSettings $wave): array
    {
        return [
            'id' => $p->id, 'invoice_id' => $p->platform_invoice_id, 'amount' => $p->amount, 'payer_phone' => $p->payer_phone,
            'status' => $p->status, 'claimed_at' => $p->claimed_at?->toIso8601String(), 'link' => $wave->linkFor($p->amount),
        ];
    }
}

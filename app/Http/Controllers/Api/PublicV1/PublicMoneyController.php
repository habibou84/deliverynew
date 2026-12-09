<?php

namespace App\Http\Controllers\Api\PublicV1;

use App\Enums\PaymentMethod;
use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\MerchantLedgerEntry;
use App\Models\MerchantPaymentMethod;
use App\Models\MerchantPayout;
use App\Services\Finance\MerchantPaymentMethods;
use App\Services\Finance\MerchantPayouts;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Jibiat\Socle\Contract\Contract;

/**
 * API publique, argent du marchand (contrat socle 1.16) : comment il veut être payé (moyens de paiement, mêmes règles
 * que dans son espace : ce qu'il ajoute ou change reste « à vérifier » par l'entreprise) et ce que l'entreprise lui
 * doit (solde et mouvements du relevé).
 */
class PublicMoneyController extends Controller
{
    public function __construct(private readonly MerchantPaymentMethods $methods, private readonly MerchantPayouts $payouts) {}

    public function paymentMethods(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->merchant($request)->paymentMethods()->get()->map(fn (MerchantPaymentMethod $m) => self::present($m)),
            'meta' => ['max' => Contract::PAYMENT_METHOD_MAX],
        ]);
    }

    public function storePaymentMethod(Request $request): JsonResponse
    {
        $merchant = $this->merchant($request);
        abort_if($merchant->paymentMethods()->count() >= Contract::PAYMENT_METHOD_MAX, 422, 'Six moyens de paiement au plus.');

        return response()->json(['data' => self::present($this->methods->add($request->user(), $merchant, $this->validated($request)))], 201);
    }

    public function updatePaymentMethod(Request $request, int $method): JsonResponse
    {
        $current = $this->find($request, $method);
        // Modification partielle : ce qui n'est pas envoyé ne change pas
        $data = $this->validated($request, $current);

        return response()->json(['data' => self::present($this->methods->update($request->user(), $current, $data))]);
    }

    public function preferPaymentMethod(Request $request, int $method): JsonResponse
    {
        return response()->json(['data' => self::present($this->methods->prefer($request->user(), $this->find($request, $method)))]);
    }

    public function destroyPaymentMethod(Request $request, int $method): Response
    {
        $this->methods->remove($request->user(), $this->find($request, $method));

        return response()->noContent();
    }

    public function balance(Request $request): JsonResponse
    {
        $merchant = $this->merchant($request);
        $summary = $this->payouts->summary($merchant);
        $last = MerchantPayout::query()->where('merchant_id', $merchant->id)->where('status', PayoutStatus::Paid->value)->latest('paid_at')->first();
        $preferred = $merchant->paymentMethods()->where('is_preferred', true)->first();

        return response()->json(['data' => [
            'currency' => $merchant->company->currency ?? 'XOF',
            'available' => $summary['available'],
            'pending_cash' => $summary['pending_cash'],
            'unpaid_total' => $summary['unpaid_total'],
            'last_payout' => $last ? ['reference' => $last->reference, 'net_amount' => $last->net_amount, 'paid_at' => $last->paid_at?->toIso8601String()] : null,
            'preferred_payment_method' => $preferred ? ['id' => $preferred->id, 'type' => $preferred->type->value, 'status' => $preferred->status, 'summary' => $preferred->summary()] : null,
        ]]);
    }

    public function balanceEntries(Request $request): JsonResponse
    {
        $request->validate(['unpaid' => ['nullable', 'boolean'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:200'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $entries = MerchantPayouts::inPeriod($this->merchant($request)->ledgerEntries()->getQuery(), $request->date('from')?->toDateString(), $request->date('to')?->toDateString())
            ->with(['order:id,tracking_code,merchant_reference,recipient_name', 'payout:id,reference,status'])
            ->when($request->boolean('unpaid'), fn ($q) => $q->whereNull('payout_id'))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 50), 1), 200));

        return response()->json([
            'data' => collect($entries->items())->map(fn (MerchantLedgerEntry $e) => [
                'id' => $e->id,
                'type' => $e->type->value,
                'type_label' => $e->type->label(),
                'amount' => $e->amount,
                'description' => $e->description,
                'order' => $e->order ? ['tracking_code' => $e->order->tracking_code, 'merchant_reference' => $e->order->merchant_reference, 'recipient_name' => $e->order->recipient_name] : null,
                'payout' => $e->payout ? ['reference' => $e->payout->reference, 'status' => $e->payout->status->value] : null,
                'created_at' => $e->created_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total()],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(MerchantPaymentMethod $m): array
    {
        return [
            'id' => $m->id,
            'type' => $m->type->value,
            'type_label' => $m->type->label(),
            'number' => $m->number,
            'display_number' => $m->displayNumber(),
            'holder_name' => $m->holder_name,
            'bank_name' => $m->bank_name,
            'payment_link' => $m->payment_link,
            'is_preferred' => $m->is_preferred,
            'status' => $m->status,
            'verified_at' => $m->verified_at?->toIso8601String(),
            'rejected_reason' => $m->rejected_reason,
            'summary' => $m->summary(),
            'updated_at' => $m->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?MerchantPaymentMethod $current = null): array
    {
        $need = $current === null ? 'required' : 'sometimes';
        $data = $request->validate([
            'type' => [$need, Rule::in(array_map(fn (PaymentMethod $p) => $p->value, MerchantPaymentMethod::TYPES))],
            'number' => [$need, 'string', 'max:60'],
            'holder_name' => ['nullable', 'string', 'max:120'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'payment_link' => ['nullable', 'url:https,http', 'max:500'],
            'is_preferred' => ['nullable', 'boolean'],
        ], [], ['number' => 'numéro', 'holder_name' => 'nom du titulaire', 'bank_name' => 'banque', 'payment_link' => 'lien de paiement']);

        if ($current !== null) {
            $data += ['type' => $current->type->value, 'number' => $current->number, 'holder_name' => $current->holder_name,
                'bank_name' => $current->bank_name, 'payment_link' => $current->payment_link];
        }

        if ($data['type'] === PaymentMethod::Bank->value) {
            abort_if(blank($data['bank_name'] ?? null), 422, 'Indiquez la banque.');
            $data['number'] = mb_strtoupper(preg_replace('/\s+/', ' ', trim($data['number'])));
        } else {
            $phone = PhoneNumber::normalize($data['number']);
            abort_unless($phone !== null && PhoneNumber::isValid($phone), 422, 'Ce numéro de téléphone n\'est pas valable.');
            $data['number'] = $phone;
        }
        $data['is_preferred'] = $request->boolean('is_preferred');

        return $data;
    }

    private function find(Request $request, int $method): MerchantPaymentMethod
    {
        return $this->merchant($request)->paymentMethods()->findOrFail($method);
    }

    private function merchant(Request $request): Merchant
    {
        return Merchant::findOrFail($request->user()->merchant_id);
    }
}

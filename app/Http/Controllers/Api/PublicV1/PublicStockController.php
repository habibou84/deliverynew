<?php

namespace App\Http\Controllers\Api\PublicV1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProductResource;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Contrat 1.20 : stock du marchand à l'entrepôt de l'entreprise, pour l'application du marchand. Il déclare les
 * produits qu'il dépose et lit les mouvements ; le stock de l'entrepôt reste tenu par l'entreprise (dépôts, retraits,
 * inventaires).
 */
class PublicStockController extends Controller
{
    private const RELATIONS = ['levels.location.hub'];

    public function store(Request $request): JsonResponse
    {
        $merchantId = $request->user()->merchant_id;
        Gate::authorize('manageFor', [Product::class, $merchantId]);

        $product = Product::create([...$request->validate($this->rules($merchantId)), 'merchant_id' => $merchantId]);

        return ProductResource::make($product->fresh()->load(self::RELATIONS))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $product): ProductResource
    {
        $model = Product::query()->where('merchant_id', $request->user()->merchant_id)->findOrFail($product);
        Gate::authorize('update', $model);

        $model->update($request->validate($this->rules($model->merchant_id, $model)));

        return ProductResource::make($model->fresh()->load(self::RELATIONS));
    }

    public function movements(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => ['nullable', 'integer'],
            'hub_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $merchantId = $request->user()->merchant_id;

        $page = StockMovement::query()
            ->with(['product' => fn ($q) => $q->withTrashed(), 'location.hub', 'order'])
            ->whereHas('product', fn ($p) => $p->withTrashed()->where('merchant_id', $merchantId))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('hub_id'), fn ($q) => $q->whereHas('location', fn ($l) => $l->where('hub_id', $request->integer('hub_id'))))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date('to')))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 50), 1), 200));

        return response()->json([
            'data' => collect($page->items())->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'type' => $m->type->value,
                'type_label' => $m->type->label(),
                'product' => ['id' => $m->product_id, 'name' => (string) $m->product?->name, 'sku' => $m->product?->sku],
                'hub_id' => $m->location?->hub_id,
                'location' => (string) $m->location?->label(),
                'on_hand_change' => (int) $m->on_hand_change,
                'reserved_change' => (int) $m->reserved_change,
                'on_hand_after' => $m->on_hand_after,
                'tracking_code' => $m->order?->tracking_code,
                'note' => $m->note,
                'created_at' => $m->created_at?->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** @return array<string, mixed> */
    private function rules(int $merchantId, ?Product $product = null): array
    {
        return [
            'name' => [$product ? 'sometimes' : 'required', 'string', 'max:255'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:60', Rule::unique('products')->where('merchant_id', $merchantId)->ignore($product)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'price' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'weight_kg' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:500'],
            'low_stock_threshold' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

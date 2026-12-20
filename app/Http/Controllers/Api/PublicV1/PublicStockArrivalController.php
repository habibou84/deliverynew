<?php

namespace App\Http\Controllers\Api\PublicV1;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\StockArrival;
use App\Services\Stock\StockArrivals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Contrat 1.27 : arrivages annoncés par le marchand (dépôt à l'entrepôt), modifiables ou annulables tant qu'ils ne
 * sont pas reçus ; l'entreprise les compte à la réception.
 */
class PublicStockArrivalController extends Controller
{
    public function __construct(private readonly StockArrivals $arrivals) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in([StockArrival::ANNOUNCED, StockArrival::RECEIVED, StockArrival::CANCELLED])], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = StockArrival::query()->with(['hub', 'lines.product'])->where('merchant_id', $request->user()->merchant_id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest('id')->paginate(min(max($request->integer('per_page', 30), 1), 100));

        return response()->json([
            'data' => collect($page->items())->map(fn (StockArrival $a) => $this->arrivals->toPublic($a))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hub_id' => ['nullable', 'integer'],
            'expected_date' => ['required', 'date', 'after_or_equal:today', 'before:+60 days'],
            'method' => ['sometimes', Rule::in(['drop_off'])],
            'note' => ['nullable', 'string', 'max:500'],
            ...$this->lineRules(true),
        ]);
        $arrival = $this->arrivals->announce(Merchant::findOrFail($request->user()->merchant_id), $data);

        return response()->json(['data' => $this->arrivals->toPublic($arrival)], 201);
    }

    public function update(Request $request, int $arrival): JsonResponse
    {
        $data = $request->validate([
            'expected_date' => ['sometimes', 'date', 'after_or_equal:today', 'before:+60 days'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            ...$this->lineRules(false),
        ]);

        return response()->json(['data' => $this->arrivals->toPublic($this->arrivals->change($this->find($request, $arrival), $data))]);
    }

    public function cancel(Request $request, int $arrival): JsonResponse
    {
        return response()->json(['data' => $this->arrivals->toPublic($this->arrivals->cancel($this->find($request, $arrival)))]);
    }

    private function find(Request $request, int $arrival): StockArrival
    {
        return StockArrival::query()->where('merchant_id', $request->user()->merchant_id)->findOrFail($arrival);
    }

    /** @return array<string, mixed> */
    private function lineRules(bool $required): array
    {
        return [
            'lines' => [$required ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockArrival;
use App\Services\Stock\StockArrivals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Stock › Arrivages : dépôts annoncés par les marchands (contrat 1.27), à recevoir et compter à l'entrepôt.
 */
class StockArrivalController extends Controller
{
    public function __construct(private readonly StockArrivals $arrivals) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $user = $request->user();
        $request->validate(['status' => ['nullable', 'in:announced,received,cancelled']]);
        $status = $request->input('status', StockArrival::ANNOUNCED);

        $arrivals = StockArrival::query()->with(['merchant', 'hub', 'lines.product', 'receiver'])
            ->when($user->merchant_id !== null, fn ($q) => $q->where('merchant_id', $user->merchant_id))
            ->where('status', $status)
            // À recevoir : du plus urgent (en retard, aujourd'hui) au plus tard ; reçus et annulés : les derniers d'abord
            ->when($status === StockArrival::ANNOUNCED, fn ($q) => $q->orderBy('expected_date')->orderBy('id'), fn ($q) => $q->latest('id'))
            ->limit(100)->get();

        return response()->json([
            'data' => $arrivals->map(fn (StockArrival $a) => $this->present($a))->values(),
            'counts' => ['announced' => StockArrival::query()->where('status', StockArrival::ANNOUNCED)
                ->when($user->merchant_id !== null, fn ($q) => $q->where('merchant_id', $user->merchant_id))->count()],
        ]);
    }

    public function receive(Request $request, int $arrival): JsonResponse
    {
        $model = StockArrival::query()->with('lines.product')->findOrFail($arrival);
        foreach ($model->lines as $line) {
            Gate::authorize('moveStock', [$line->product, $model->hub_id]);
        }
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.id' => ['required', 'integer'],
            'lines.*.received' => ['required', 'integer', 'min:0', 'max:100000'],
            'difference_note' => ['nullable', 'string', 'max:500'],
        ]);
        $counted = collect($data['lines'])->mapWithKeys(fn ($l) => [(int) $l['id'] => (int) $l['received']])->all();

        $received = $this->arrivals->receive($model, $counted, $data['difference_note'] ?? null, $request->user());

        return response()->json(['data' => $this->present($received->load(['merchant', 'receiver']))]);
    }

    /** @return array<string, mixed> */
    private function present(StockArrival $arrival): array
    {
        $public = $this->arrivals->toPublic($arrival);
        $public['lines'] = $arrival->lines->map(fn ($line, $i) => ['id' => $line->id] + $public['lines'][$i])->values()->all();

        return $public + [
            'merchant' => ['id' => $arrival->merchant_id, 'business_name' => $arrival->merchant?->business_name],
            'received_by' => $arrival->receiver?->name,
        ];
    }
}

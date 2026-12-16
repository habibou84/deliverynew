<?php

namespace App\Http\Controllers\Api\PublicV1;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicV1\UpdatePublicOrderRequest;
use App\Http\Requests\V1\StoreOrderRequest;
use App\Http\Resources\PublicV1\PublicOrderResource;
use App\Http\Resources\V1\ProductResource;
use App\Http\Resources\V1\ZoneResource;
use App\Models\CourierRating;
use App\Models\Hub;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Product;
use App\Models\Zone;
use App\Services\Couriers\CourierRatings;
use App\Services\Couriers\LiveAvailability;
use App\Services\Orders\Cancellations;
use App\Services\Orders\DeliveryDay;
use App\Services\Orders\OrderReassignments;
use App\Services\Orders\OrderService;
use App\Services\Orders\OrderWorkflow;
use App\Services\Orders\Reschedules;
use App\Services\Pricing\PricingService;
use App\Services\Pricing\TariffList;
use App\Services\Reports\OrderSummary;
use App\Services\Reports\Statistics;
use App\Services\Zones\StandardZones;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API publique d'un marchand (/api/public/v1), authentifiée par clé API.
 * Mêmes règles que l'application du marchand : la clé agit au nom d'un de ses comptes.
 */
class PublicApiController extends Controller
{
    private const RELATIONS = ['company', 'deliveryZone', 'pickupZone', 'items', 'lastIncidentReason', 'attachments', 'courierRatings', 'pendingChange'];

    public function zones(): AnonymousResourceCollection
    {
        // Sans les adresses de l'ancienne application : elles ne servent qu'aux commandes reprises
        return ZoneResource::collection(Zone::query()->offered()->with('parent')->orderBy('name')->get());
    }

    public function hubs(): JsonResponse
    {
        return response()->json(['data' => Hub::query()->active()->orderBy('name')->get()
            ->map(fn (Hub $h) => ['id' => $h->id, 'name' => $h->name, 'zone_id' => $h->zone_id])]);
    }

    /**
     * Journée de livraison de l'entreprise : ouverte ou fermée (heure limite passée, fermée par l'agence),
     * et premier jour de livraison possible. L'application du marchand l'affiche avant d'envoyer une course.
     */
    public function deliveryDay(Request $request, DeliveryDay $day): JsonResponse
    {
        $status = $day->status($request->user()->company, merchant: $request->user()->merchant);

        return response()->json(['data' => [
            'closed' => $status['closed'],
            'reason' => $status['reason'],
            'message' => $status['message'],
            'cutoff_time' => $status['cutoff_time'],
            'today' => $status['today'],
            'next_day' => $status['next_day'],
            // Premier jour où une nouvelle course peut être livrée
            'earliest_delivery_date' => $status['closed'] ? $status['next_day'] : $status['today'],
        ]]);
    }

    /**
     * Disponibilité en direct des livreurs de l'entreprise (contrat 1.26) : depuis un point de départ (son lieu de
     * ramassage habituel par défaut) et vers une destination quand elle est donnée. « live » faux hors formule Pro.
     */
    public function availability(Request $request, LiveAvailability $live, StandardZones $standard): JsonResponse
    {
        $data = $request->validate([
            'pickup_place' => ['nullable', 'string', 'max:120'],
            'delivery_place' => ['nullable', 'string', 'max:120'],
        ]);
        $merchant = Merchant::findOrFail($request->user()->merchant_id);

        $pickup = null;
        if (isset($data['pickup_place'])) {
            $pickup = $standard->zoneForPlace($merchant->company_id, $data['pickup_place'])?->load('parent');
            if ($pickup === null || ! $pickup->acceptsPickup()) {
                throw ValidationException::withMessages(['pickup_place' => 'Pas de ramassage à ce point de départ.']);
            }
        }
        $delivery = isset($data['delivery_place']) ? $standard->zoneForPlace($merchant->company_id, $data['delivery_place']) : null;

        return response()->json(['data' => $live->forMerchant($merchant, $pickup, $delivery)]);
    }

    public function quote(Request $request, PricingService $pricing): JsonResponse
    {
        return app(QuoteController::class)($request, $pricing);
    }

    /**
     * Prix du marchand depuis un point de départ (contrat 1.24) ; sans pickup_place, depuis son lieu de ramassage.
     */
    public function tariffs(Request $request, TariffList $tariffs): JsonResponse
    {
        $data = $request->validate(['pickup_place' => ['nullable', 'string', 'max:120']]);
        $merchant = Merchant::findOrFail($request->user()->merchant_id);

        return response()->json(['data' => $tariffs->for($merchant, $data['pickup_place'] ?? null)]);
    }

    public function orders(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::enum(OrderStatus::class)],
            'merchant_reference' => ['nullable', 'string', 'max:100'],
            'updated_since' => ['nullable', 'date'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $orders = $this->query($request)
            ->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', $request->input('status')))
            ->when($request->filled('merchant_reference'), fn ($q) => $q->where('merchant_reference', $request->string('merchant_reference')))
            ->when($request->filled('updated_since'), fn ($q) => $q->where('updated_at', '>=', $request->date('updated_since')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date('to')))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 30), 1), 100));

        return PublicOrderResource::collection($orders);
    }

    /**
     * Applications partenaires reconnues (en-tête X-Client-App) : la course garde leur nom comme origine, pour
     * mesurer le volume qu'elles apportent.
     */
    public const CLIENT_APPS = ['jibiat-marchand' => 'ecommerce_app'];

    public function store(StoreOrderRequest $request, OrderService $service, OrderReassignments $reassignments): JsonResponse
    {
        $user = $request->user();
        $source = self::CLIENT_APPS[strtolower((string) $request->header('X-Client-App'))] ?? 'api';
        $data = $request->validated();
        // Contrat 1.19 : colis en retour du marchand qui part avec cette course (pas de ramassage)
        $reuse = filled($data['reuse_tracking_code'] ?? null) ? $this->returningParcel($request, $data['reuse_tracking_code']) : null;
        unset($data['reuse_tracking_code'], $data['reuse_order_id']);

        $order = DB::transaction(function () use ($service, $user, $data, $source, $reuse, $reassignments) {
            $order = $service->create($user, Merchant::findOrFail($user->merchant_id), $data, $source);

            return $reuse === null ? $order : $reassignments->reassign($user, $reuse, $order);
        });

        return PublicOrderResource::make($order->fresh()->load(self::RELATIONS))->response()->setStatusCode(201);
    }

    /**
     * Contrat 1.19 : colis en retour du marchand, pas encore rendus, qui peuvent partir avec une autre commande du
     * même article. Filtre facultatif par article (items[][label], description) ; sans filtre, tous.
     */
    public function returningParcels(Request $request, OrderReassignments $reassignments): JsonResponse
    {
        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.label' => ['nullable', 'string', 'max:255'],
        ]);
        $merchant = Merchant::findOrFail($request->user()->merchant_id);
        $items = array_map(fn ($i) => ['label' => $i['label'] ?? null], $data['items'] ?? []);
        $filtered = collect($items)->pluck('label')->filter()->isNotEmpty() || filled($data['description'] ?? null);
        $list = $filtered ? $reassignments->returningFor($merchant, $items, $data['description'] ?? null) : $reassignments->returningOf($merchant);

        return response()->json(['data' => $list->map(fn (Order $o) => [
            'tracking_code' => $o->tracking_code,
            'merchant_reference' => $o->merchant_reference,
            'status' => $o->status->value,
            'status_label' => $o->statusLabel(),
            'recipient_name' => $o->recipient_name,
            'zone' => $o->deliveryZone?->fullName() ?? $o->deliveryZone?->name,
            'content' => $o->items->isNotEmpty() ? $o->items->map(fn ($i) => "{$i->quantity} × {$i->label}")->implode(', ') : $o->description,
            'items' => $o->items->map(fn ($i) => ['label' => (string) $i->label, 'quantity' => (int) $i->quantity])->values(),
            'items_amount' => (int) $o->items_amount,
            'created_at' => $o->created_at?->toIso8601String(),
        ])->values()]);
    }

    /** Le colis à réutiliser : une course du marchand, sinon le champ est refusé (jamais celle d'un autre) */
    private function returningParcel(Request $request, string $trackingCode): Order
    {
        $order = $this->query($request)->where('tracking_code', mb_strtoupper(trim($trackingCode)))->first();
        if ($order === null) {
            throw new BusinessRuleException("Aucun de vos colis ne porte le code {$trackingCode}.", 'reuse_tracking_code');
        }
        Gate::authorize('update', $order);

        return $order;
    }

    public function show(Request $request, string $trackingCode): PublicOrderResource
    {
        return PublicOrderResource::make($this->find($request, $trackingCode)->load([
            ...self::RELATIONS,
            'events' => fn ($q) => $q->where('visible_to_merchant', true)->with('incidentReason')->orderBy('id'),
        ]));
    }

    public function cancel(Request $request, string $trackingCode, Cancellations $cancellations): PublicOrderResource
    {
        // Contrat 1.9 : motif de la liste (reason_code) et précision ; un texte seul vaut « Autre »
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'reason_code' => ['nullable', 'string', 'max:40']]);

        $order = $cancellations->cancel($request->user(), $this->find($request, $trackingCode), OrderStatus::Cancelled, [
            'cancel_reason_code' => $data['reason_code'] ?? null,
            'cancel_reason' => $data['reason'] ?? null,
        ]);

        return PublicOrderResource::make($order->fresh()->load(self::RELATIONS));
    }

    /**
     * Contrat 1.10 : nouvelle date pour un colis pas ramassé à sa date (entre aujourd'hui et
     * Contract::RESCHEDULE_MAX_DAYS jours). L'annulation passe par …/cancel.
     */
    public function reschedule(Request $request, string $trackingCode, Reschedules $reschedules): PublicOrderResource
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $order = $this->find($request, $trackingCode);
        Gate::authorize('update', $order);

        return PublicOrderResource::make($reschedules->chooseDate($order, $data['date'], $request->user(), 'api')->load(self::RELATIONS));
    }

    /**
     * Modification par le marchand : tout avant le ramassage (le prix est recalculé), seulement la livraison
     * ensuite, rien une fois le colis en route ou livré (règles de OrderService::update).
     */
    public function update(UpdatePublicOrderRequest $request, string $trackingCode, OrderService $service): PublicOrderResource
    {
        $order = $this->find($request, $trackingCode);
        Gate::authorize('update', $order);
        $this->channel($request);

        // Même règle que dans l'application : un changement qui touche le prix peut attendre la validation de l'agence
        return PublicOrderResource::make($service->update($request->user(), $order, $request->validated(), ['approval' => true])->fresh()->load(self::RELATIONS));
    }

    /**
     * Aperçu d'une modification avant de l'enregistrer (contrat 1.18) : ce qui change, le nouveau tarif, le montant à
     * encaisser, et si elle attendra la validation de l'entreprise. Rien n'est enregistré.
     */
    public function editPreview(UpdatePublicOrderRequest $request, string $trackingCode, OrderService $service): JsonResponse
    {
        $order = $this->find($request, $trackingCode);
        Gate::authorize('update', $order);

        return response()->json(['data' => $service->preview($request->user(), $order, $request->validated())]);
    }

    /**
     * Suite d'une livraison échouée, choisie par le marchand : relivrer à une date, ou faire revenir le colis.
     */
    public function decision(Request $request, string $trackingCode, OrderWorkflow $workflow, OrderService $service): PublicOrderResource
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['redeliver', 'return'])],
            'date' => ['required_if:decision,redeliver', 'nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['decision' => 'décision', 'date' => 'date de livraison']);
        $order = $this->find($request, $trackingCode);
        if (! $order->needsDecision()) {
            throw new BusinessRuleException('Aucune décision n\'est attendue pour cette course.', 'decision');
        }
        $this->channel($request);

        if ($data['decision'] === 'redeliver') {
            $workflow->transition($request->user(), $order, OrderStatus::Rescheduled, [
                'rescheduled_to' => $data['date'], 'note' => $data['note'] ?? null,
            ]);
        } else {
            Gate::authorize('requestReturn', $order);
            $service->requestReturn($request->user(), $order, $data['note'] ?? null);
        }

        return PublicOrderResource::make($order->fresh()->load(self::RELATIONS));
    }

    /**
     * Retour du colis demandé par le marchand (colis déjà ramassé : avant, il annule la course).
     */
    public function returnRequest(Request $request, string $trackingCode, OrderService $service): PublicOrderResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $order = $this->find($request, $trackingCode);
        Gate::authorize('requestReturn', $order);
        $this->channel($request);

        $service->requestReturn($request->user(), $order, $data['note'] ?? null);

        return PublicOrderResource::make($order->fresh()->load(self::RELATIONS));
    }

    /**
     * Note du marchand pour l'agence et le livreur (« appeler avant », « portail bleu »…).
     */
    public function note(Request $request, string $trackingCode, OrderService $service): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], [], ['note' => 'note']);
        $order = $this->find($request, $trackingCode);
        Gate::authorize('addNote', $order);
        $this->channel($request);

        $service->addNote($request->user(), $order, $data['note']);

        return response()->json(['data' => ['tracking_code' => $order->tracking_code, 'note' => $data['note']]], 201);
    }

    /**
     * Note du livreur par le marchand (contrat 1.3) : course livrée, 7 jours au plus, une seule fois.
     */
    public function rate(Request $request, string $trackingCode, CourierRatings $ratings): PublicOrderResource
    {
        $data = $this->validateRating($request);
        $order = $this->find($request, $trackingCode);
        Gate::authorize('rate', $order);

        $ratings->record($order, CourierRating::SOURCE_MERCHANT, $data['score'], $data['tags'] ?? [], $data['comment'] ?? null, 'api', $request->user());

        return PublicOrderResource::make($order->fresh()->load(self::RELATIONS));
    }

    /**
     * @return array{score: int, tags?: list<string>, comment?: ?string}
     */
    public static function validateRating(Request $request): array
    {
        return $request->validate([
            'score' => ['required', 'integer', 'between:1,5'],
            'tags' => ['nullable', 'array', 'max:7'],
            'tags.*' => ['string', Rule::in(array_keys(CourierRating::tagsFor(CourierRating::SOURCE_MERCHANT)))],
            'comment' => ['nullable', 'string', 'max:500'],
        ], [], ['score' => 'note', 'tags' => 'remarques', 'comment' => 'commentaire']);
    }

    public function summary(Request $request, OrderSummary $summary): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return response()->json(['data' => $summary->build(
            $this->query($request),
            $request->date('from') ?? today()->startOfMonth(),
            $request->date('to') ?? today(),
        )]);
    }

    /**
     * Contrat 1.21 : qualité des livraisons du marchand sur une période (un an au plus, par défaut le mois en cours) :
     * premier passage, jour même, délais, motifs d'échec, issues, communes. Mêmes calculs que son écran Statistiques.
     */
    public function reportDeliveries(Request $request, Statistics $statistics): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [], ['from' => 'début', 'to' => 'fin']);

        $merchant = Merchant::findOrFail($request->user()->merchant_id);
        $today = CarbonImmutable::now($merchant->company?->timezone ?: config('app.timezone'))->startOfDay();
        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from')) : $today->startOfMonth();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to')) : $today;
        if ($to->lessThan($from) || $from->diffInDays($to) + 1 > Statistics::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choisissez une période d\'un an au plus.']);
        }

        $stats = $statistics->forMerchant($merchant);
        $deliveries = $stats->deliveries($from, $to);

        return response()->json(['data' => [
            ...collect($deliveries)->only(['period', 'delivered', 'first_attempt_rate', 'average_attempts', 'same_day_rate', 'delays', 'failed_attempts', 'failure_reasons', 'outcomes'])->all(),
            'zones' => collect($stats->zones($from, $to, false)['zones'])->filter(fn (array $z) => $z['delivered'] + $z['failed'] > 0)->take(8)
                ->map(fn (array $z) => collect($z)->only(['name', 'delivered', 'failed', 'success_rate'])->all())->values(),
        ]]);
    }

    public function products(Request $request): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:200'], 'search' => ['nullable', 'string', 'max:100']]);

        $products = Product::query()
            ->where('merchant_id', $request->user()->merchant_id)
            ->where('is_active', true)
            ->when($request->filled('search'), fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($request->string('search')).'%']))
            ->with('levels.location.hub')
            ->orderBy('name')
            ->paginate(min(max($request->integer('per_page', 50), 1), 100));

        return ProductResource::collection($products);
    }

    /**
     * Photo de preuve (ramassage, livraison, incident), servie par un lien signé de PublicOrderResource.
     */
    public function attachment(int $attachment): StreamedResponse
    {
        $model = OrderAttachment::query()->findOrFail($attachment);

        return Storage::disk($model->disk)->response($model->path);
    }

    /**
     * Application d'où vient l'action (« Jibiat Marchand », sinon « API ») : notée dans l'historique de la course.
     */
    private function channel(Request $request): void
    {
        Context::add('order_channel', strtolower((string) $request->header('X-Client-App')) === 'jibiat-marchand' ? 'Jibiat Marchand' : 'API');
    }

    private function query(Request $request): Builder
    {
        return Order::query()->where('merchant_id', $request->user()->merchant_id);
    }

    private function find(Request $request, string $trackingCode): Order
    {
        return $this->query($request)->where('tracking_code', mb_strtoupper($trackingCode))->firstOrFail();
    }
}

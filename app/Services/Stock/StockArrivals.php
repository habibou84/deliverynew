<?php

namespace App\Services\Stock;

use App\Enums\Role;
use App\Enums\WebhookEvent;
use App\Exceptions\BusinessRuleException;
use App\Models\Hub;
use App\Models\Merchant;
use App\Models\Product;
use App\Models\StockArrival;
use App\Models\StockLocation;
use App\Models\User;
use App\Notifications\StockArrivalNotice;
use App\Services\Webhooks\WebhookDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Arrivages (contrat 1.27) : le marchand annonce un dépôt à l'entrepôt (jour, produits, quantités), l'entreprise le
 * compte à la réception. Les quantités comptées font foi : elles entrent dans le stock (mouvements « receipt ») et la
 * boutique reçoit l'arrivage compté (webhook stock.arrival_received), avec l'écart expliqué.
 */
class StockArrivals
{
    public function __construct(private readonly StockKeeper $stock, private readonly WebhookDispatcher $webhooks) {}

    /**
     * @param  array{hub_id?: ?int, expected_date: string, method?: string, note?: ?string, lines: list<array{product_id: int, quantity: int}>}  $data
     */
    public function announce(Merchant $merchant, array $data): StockArrival
    {
        $hub = $this->hub($merchant, $data['hub_id'] ?? null);
        $lines = $this->lines($merchant, $data['lines']);

        $arrival = DB::transaction(function () use ($merchant, $hub, $data, $lines) {
            $arrival = StockArrival::create([
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
                'hub_id' => $hub->id,
                'status' => StockArrival::ANNOUNCED,
                'expected_date' => $data['expected_date'],
                'method' => $data['method'] ?? 'drop_off',
                'note' => $data['note'] ?? null,
            ]);
            $arrival->lines()->createMany($lines);

            return $arrival;
        });

        $total = array_sum(array_column($lines, 'announced'));
        $this->notifyAgents($arrival, 'Arrivage annoncé · '.$merchant->business_name,
            "{$total} article(s) pour l'entrepôt {$hub->name}, le ".$arrival->expected_date->format('d/m').'.');

        return $this->fresh($arrival);
    }

    /**
     * @param  array{expected_date?: string, note?: ?string, lines?: list<array{product_id: int, quantity: int}>}  $data
     */
    public function change(StockArrival $arrival, array $data): StockArrival
    {
        $this->ensureAnnounced($arrival);
        $lines = isset($data['lines']) ? $this->lines($arrival->merchant, $data['lines']) : null;

        DB::transaction(function () use ($arrival, $data, $lines) {
            $arrival->fill(array_intersect_key($data, array_flip(['expected_date', 'note'])));
            if ($arrival->isDirty('expected_date')) {
                $arrival->late_notified_at = null;
            }
            $arrival->save();
            if ($lines !== null) {
                $arrival->lines()->delete();
                $arrival->lines()->createMany($lines);
            }
        });

        return $this->fresh($arrival);
    }

    public function cancel(StockArrival $arrival): StockArrival
    {
        $this->ensureAnnounced($arrival);
        $arrival->update(['status' => StockArrival::CANCELLED, 'cancelled_at' => now()]);

        return $this->fresh($arrival);
    }

    /**
     * Réception : quantité comptée par ligne (absente : comme annoncée), entrée en stock à l'entrepôt de l'arrivage.
     *
     * @param  array<int, int>  $counted  quantité comptée par identifiant de ligne
     */
    public function receive(StockArrival $arrival, array $counted, ?string $differenceNote, User $actor): StockArrival
    {
        $arrival = DB::transaction(function () use ($arrival, $counted, $differenceNote, $actor) {
            $arrival = StockArrival::query()->lockForUpdate()->findOrFail($arrival->id);
            $this->ensureAnnounced($arrival);
            $location = $this->stock->location($arrival->merchant, $arrival->hub);

            $differs = false;
            foreach ($arrival->lines()->with('product')->get() as $line) {
                $quantity = max(0, (int) ($counted[$line->id] ?? $line->announced));
                $differs = $differs || $quantity !== $line->announced;
                $line->update(['received' => $quantity]);
                if ($quantity > 0) {
                    $this->stock->receive($actor, $line->product, $location, $quantity, 'Arrivage '.$arrival->reference());
                }
            }
            if ($differs && blank($differenceNote)) {
                throw new BusinessRuleException('Le compte diffère de l\'annonce : expliquez l\'écart pour la boutique.', 'difference_note');
            }

            $arrival->update([
                'status' => StockArrival::RECEIVED,
                'received_at' => now(),
                'received_by' => $actor->id,
                'difference_note' => $differs ? $differenceNote : null,
            ]);

            return $arrival;
        });

        $arrival = $this->fresh($arrival);
        $this->webhooks->dispatch($arrival->company_id, $arrival->merchant_id, WebhookEvent::StockArrivalReceived->value, ['arrival' => $this->toPublic($arrival)]);

        return $arrival;
    }

    /**
     * Arrivages dont le jour est passé : les agents de dépôt sont prévenus une fois (le lendemain du jour annoncé).
     */
    public function notifyLate(): int
    {
        $late = StockArrival::withoutGlobalScopes()->with(['merchant', 'hub'])->where('status', StockArrival::ANNOUNCED)
            ->whereDate('expected_date', '<', today())->whereNull('late_notified_at')->get();
        foreach ($late as $arrival) {
            $arrival->update(['late_notified_at' => now()]);
            $this->notifyAgents($arrival, 'Arrivage en retard · '.$arrival->merchant?->business_name,
                'Annoncé pour le '.$arrival->expected_date->format('d/m').' à l\'entrepôt '.$arrival->hub?->name.', pas encore reçu.');
        }

        return $late->count();
    }

    /**
     * Arrivage tel que le contrat le décrit (schéma stock-arrival).
     *
     * @return array<string, mixed>
     */
    public function toPublic(StockArrival $arrival): array
    {
        $arrival->loadMissing(['hub', 'lines.product']);
        $received = $arrival->status === StockArrival::RECEIVED;

        return [
            'id' => $arrival->id,
            'reference' => $arrival->reference(),
            'status' => $arrival->status,
            'is_late' => $arrival->isLate(),
            'hub' => ['id' => $arrival->hub_id, 'name' => (string) $arrival->hub?->name],
            'expected_date' => $arrival->expected_date->toDateString(),
            'method' => $arrival->method,
            'note' => $arrival->note,
            'lines' => $arrival->lines->map(fn ($line) => [
                'product' => ['id' => $line->product_id, 'sku' => $line->product?->sku, 'name' => (string) $line->product?->name],
                'announced' => $line->announced,
                'received' => $line->received,
            ])->values()->all(),
            'announced_total' => (int) $arrival->lines->sum('announced'),
            'received_total' => $received ? (int) $arrival->lines->sum('received') : null,
            'difference_note' => $arrival->difference_note,
            'received_at' => $arrival->received_at?->toIso8601String(),
            'cancelled_at' => $arrival->cancelled_at?->toIso8601String(),
            'created_at' => $arrival->created_at->toIso8601String(),
        ];
    }

    private function fresh(StockArrival $arrival): StockArrival
    {
        return $arrival->fresh(['hub', 'merchant', 'lines.product']);
    }

    private function ensureAnnounced(StockArrival $arrival): void
    {
        if ($arrival->status !== StockArrival::ANNOUNCED) {
            throw new BusinessRuleException($arrival->status === StockArrival::RECEIVED ? 'Cet arrivage est déjà reçu.' : 'Cet arrivage est annulé.');
        }
    }

    /**
     * Entrepôt choisi, sinon celui où le marchand a déjà du stock, sinon le premier entrepôt de l'entreprise.
     */
    private function hub(Merchant $merchant, ?int $hubId): Hub
    {
        $hubs = Hub::withoutGlobalScopes()->where('company_id', $merchant->company_id)->where('is_active', true);
        if ($hubId !== null) {
            return (clone $hubs)->find($hubId) ?? throw new BusinessRuleException('Entrepôt introuvable.', 'hub_id');
        }
        $usual = StockLocation::withoutGlobalScopes()->where('merchant_id', $merchant->id)->whereNotNull('hub_id')->orderBy('id')->value('hub_id');

        return ($usual ? (clone $hubs)->find($usual) : null) ?? $hubs->orderBy('id')->first()
            ?? throw new BusinessRuleException('Cette entreprise n\'a pas d\'entrepôt.', 'hub_id');
    }

    /**
     * Lignes de l'annonce : produits déclarés par ce marchand, une ligne par produit (quantités additionnées).
     *
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return list<array{product_id: int, announced: int}>
     */
    private function lines(Merchant $merchant, array $lines): array
    {
        $byProduct = [];
        foreach ($lines as $line) {
            $byProduct[(int) $line['product_id']] = ($byProduct[(int) $line['product_id']] ?? 0) + (int) $line['quantity'];
        }
        $known = Product::withoutGlobalScopes()->where('merchant_id', $merchant->id)->whereIn('id', array_keys($byProduct))->pluck('id')->all();
        if (array_diff(array_keys($byProduct), $known) !== []) {
            throw new BusinessRuleException('Produit inconnu : déclarez-le d\'abord (POST /products).', 'lines');
        }

        return array_map(fn ($id, $qty) => ['product_id' => $id, 'announced' => $qty], array_keys($byProduct), array_values($byProduct));
    }

    private function notifyAgents(StockArrival $arrival, string $title, string $body): void
    {
        DB::afterCommit(function () use ($arrival, $title, $body) {
            $users = User::forCompany($arrival->company_id)->where('status', 'active')->whereNull('merchant_id')
                ->whereHas('roles', fn ($r) => $r->whereIn('name', [Role::Admin->value, Role::HubAgent->value]))->get();
            if ($users->isNotEmpty()) {
                Notification::send($users, new StockArrivalNotice($arrival, $title, $body));
            }
        });
    }
}

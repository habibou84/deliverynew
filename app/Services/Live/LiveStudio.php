<?php

namespace App\Services\Live;

use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\PlatformFeature;
use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\Live;
use App\Models\LiveAiCard;
use App\Models\LiveCharge;
use App\Models\LiveItem;
use App\Models\LiveOrder;
use App\Models\LivePayment;
use App\Models\Merchant;
use App\Models\MerchantLedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformCredit;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\User;
use App\Notifications\LiveOrderReceived;
use App\Services\Orders\OrderService;
use App\Services\Payments\PayDunya;
use App\Services\Stock\StockKeeper;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Outil live des e-commerçants : préparation (produits, codes A1, A2…), fiche produit par l'IA (seul usage de l'IA,
 * compté), démarrage payant, commandes prises pendant le direct (courses créées chez l'agence), conseils calculés,
 * bilan. Les frais sont débités à l'e-commerçant (ou offerts par l'agence) ; la part de Jibiat va sur la facture
 * de la plateforme.
 */
class LiveStudio
{
    public const DEFAULTS = [
        'enabled' => true,
        // Lives payants : éteint, tous les lives sont gratuits et rien n'est compté
        'paid' => true,
        // Comme Jibiat Marchand : chaque commande reçue en live est retirée d'un solde de commandes, rechargé par
        // packs (fiches IA incluses). Pack : commandes, prix, fiches IA.
        'pack1_orders' => 100, 'pack1_price' => 2500, 'pack1_cards' => 100,
        'pack2_orders' => 300, 'pack2_price' => 6000, 'pack2_cards' => 300,
        'pack3_orders' => 1000, 'pack3_price' => 15000, 'pack3_cards' => 1000,
        // Commandes en live offertes au départ, pour découvrir
        'free_orders' => 50,
        // Commandes minimum dans le solde pour démarrer un live
        'min_orders' => 10,
        // Fiches IA comprises dans chaque live (0 : seulement celles des packs, du forfait et du départ)
        'cards_per_live' => 0,
        // Fiches IA offertes une fois, au premier live préparé
        'welcome_cards' => 20,
        // Illimité 30 jours : lives sans compter les commandes
        'price_month' => 7000,
        'cards_per_month' => 1000,
        // Anciens packs de fiches IA seules (paiements en cours avant les packs de commandes)
        'pack_price' => 500,
        'pack_cards' => 20,
        'agency_share' => 0,
        'retakes' => 3,
        'cards_per_day' => 50,
        'items_per_card' => 9,
        'low_stock' => 3,
        'idle_minutes' => 15,
        'risk_refusals' => 3,
        'min_sales_range' => 20,
        'monthly_ai_cap' => 200000,
        // Relier son WhatsApp par code d'association ou QR code (non officiel), proposé à côté de la connexion officielle
        'qr_whatsapp' => false,
    ];

    /** Pack mis en avant (comme Jibiat Marchand) */
    public const ADVISED_PACK = 2;

    /** Formules comptées à la commande : « tier » = anciens lives au palier, encore ouverts au changement */
    public const COUNTED = ['orders', 'tier', 'offered'];

    /** Un live resté ouvert plus longtemps est fermé (et compté) tout seul */
    public const MAX_HOURS = 12;

    /** Statuts d'une course refusée ou revenue : clients à risque */
    private const REFUSED = [OrderStatus::Returned, OrderStatus::Returning, OrderStatus::ReturnAssigned, OrderStatus::Cancelled];

    public function __construct(
        private readonly OrderService $orders,
        private readonly StockKeeper $stock,
        private readonly ProductRecognizer $recognizer,
    ) {}

    /** @return array<string, int|bool> */
    public function settings(): array
    {
        $stored = json_decode((string) PlatformSetting::get('live.settings'), true) ?: [];

        return [...self::DEFAULTS, ...array_intersect_key($stored, self::DEFAULTS)];
    }

    /** @param array<string, mixed> $values */
    public function updateSettings(array $values): array
    {
        $settings = [...$this->settings(), ...array_intersect_key($values, self::DEFAULTS)];
        PlatformSetting::put('live.settings', json_encode($settings));

        return $settings;
    }

    // ── Offre de l'e-commerçante ───────────────────────────────────────────────────────────────────

    public function monthlyActive(Merchant $merchant): bool
    {
        return $merchant->live_plan_until !== null && $merchant->live_plan_until->isFuture();
    }

    /** Commandes en live offertes qui restent (celles du départ et celles données par la console) */
    public function freeLeft(Merchant $merchant): int
    {
        return max(0, (int) $this->settings()['free_orders'] + (int) $merchant->live_orders_bonus - (int) $merchant->live_orders_used);
    }

    /** Solde de commandes en live : offertes qui restent + achetées (peut passer sous zéro après un gros live) */
    public function ordersLeft(Merchant $merchant): int
    {
        return $this->freeLeft($merchant) + (int) $merchant->live_order_credits;
    }

    /**
     * Les 3 packs : commandes, prix, fiches IA incluses, prix par commande.
     *
     * @return list<array{index: int, orders: int, price: int, cards: int, unit: int, advised: bool}>
     */
    public function packs(): array
    {
        $s = $this->settings();

        return array_map(fn (int $i) => [
            'index' => $i, 'orders' => (int) $s["pack{$i}_orders"], 'price' => (int) $s["pack{$i}_price"], 'cards' => (int) $s["pack{$i}_cards"],
            'unit' => $s["pack{$i}_orders"] > 0 ? (int) round($s["pack{$i}_price"] / $s["pack{$i}_orders"]) : 0, 'advised' => $i === self::ADVISED_PACK,
        ], [1, 2, 3]);
    }

    /** @return array{index: int, orders: int, price: int, cards: int, unit: int, advised: bool} */
    public function pack(int $index): array
    {
        return collect($this->packs())->firstWhere('index', $index) ?? throw new BusinessRuleException('Pack inconnu.', 'pack');
    }

    /** Prix d'une commande sans pack acheté (retenue sur le reversement, ou payée par l'agence) : celui du petit pack */
    public function unitPrice(): int
    {
        return $this->packs()[0]['unit'];
    }

    /** Courses créées pendant ce live (toutes, même annulées ensuite : la commande a été prise) */
    public function ordersOf(Live $live): int
    {
        return LiveOrder::query()->where('live_id', $live->id)->whereNotNull('order_id')->distinct()->count('order_id');
    }

    /**
     * Le prochain live compté à la commande peut-il démarrer : au moins le minimum de commandes dans le solde. Sans
     * paiement en ligne (PayDunya pas configuré), les commandes au-delà du solde sont retenues sur les reversements.
     */
    public function canStart(Merchant $merchant): bool
    {
        return ! $this->paysOnline($merchant) || $this->ordersLeft($merchant) >= (int) $this->settings()['min_orders'];
    }

    /** Fiches IA du forfait utilisées depuis le début du forfait en cours */
    public function monthlyCardsUsed(Merchant $merchant): int
    {
        if (! $this->monthlyActive($merchant)) {
            return 0;
        }

        return LiveAiCard::forCompany($merchant->company_id)->where('merchant_id', $merchant->id)->where('source', 'monthly')
            ->where('created_at', '>=', $merchant->live_plan_until->copy()->subDays(30))->count();
    }

    /** @return array<string, mixed> */
    public function offer(Merchant $merchant): array
    {
        $s = $this->settings();
        $company = $merchant->company;

        return [
            'enabled' => (bool) $s['enabled'] && $company?->hasFeature(PlatformFeature::Live) !== false,
            'offered_by_company' => (bool) $company?->live_offered,
            // Nom de l'agence de livraison, mis en avant dans « Comment ça marche » (Jibiat reste discret)
            'agency' => $company?->name,
            // Paiement en ligne (Orange Money, MTN, Moov, Wave, carte) : sinon retenu sur le prochain reversement
            'pay_online' => $this->paysOnline($merchant),
            'paid' => (bool) $s['paid'],
            'next_plan' => $this->nextPlan($merchant),
            // Payé à la commande : packs, commandes offertes, solde, et peut-on démarrer sans recharger
            'packs' => $this->packs(),
            'unit_price' => $this->unitPrice(),
            'free_orders' => (int) $s['free_orders'] + (int) $merchant->live_orders_bonus,
            'free_left' => $this->freeLeft($merchant),
            'orders_left' => $this->ordersLeft($merchant),
            'min_orders' => (int) $s['min_orders'],
            'can_start' => $this->nextPlan($merchant) !== 'orders' || $this->canStart($merchant),
            'monthly_until' => $this->monthlyActive($merchant) ? $merchant->live_plan_until : null,
            'monthly_cards_left' => $this->monthlyActive($merchant) ? max(0, $s['cards_per_month'] - $this->monthlyCardsUsed($merchant)) : 0,
            'extra_cards' => (int) $merchant->live_extra_cards,
            'prices' => [
                'cards_per_live' => $s['cards_per_live'],
                'welcome_cards' => $s['welcome_cards'],
                'month' => $s['price_month'], 'cards_per_month' => $s['cards_per_month'],
            ],
            // Derniers lives comptés : commandes et prix
            'billed_lives' => Live::forCompany($merchant->company_id)->where('merchant_id', $merchant->id)->whereNotNull('billed_at')
                ->whereIn('plan', self::COUNTED)->latest('billed_at')->limit(20)->get(['id', 'name', 'plan', 'started_at', 'billed_orders', 'billed_offered', 'billed_amount'])
                ->map(fn (Live $l) => ['id' => $l->id, 'name' => $l->name, 'plan' => $l->plan, 'started_at' => $l->started_at, 'orders' => $l->billed_orders, 'offered' => $l->billed_offered, 'amount' => $l->billed_amount])->all(),
            'items_per_card' => $s['items_per_card'],
            // Numéro de la carte : celui qui reçoit les commandes automatiques, sinon celui de la boutique
            'phone' => app(LiveWhatsApp::class)->cardPhone($merchant),
        ];
    }

    // ── Préparation ───────────────────────────────────────────────────────────────────────────────

    /** Live en préparation (un seul à la fois), créé au besoin */
    public function draft(Merchant $merchant, User $user): Live
    {
        $this->ensureEnabled($merchant->loadMissing('company')->company);
        $this->giveWelcomeCards($merchant);

        return Live::forCompany($merchant->company_id)->where('merchant_id', $merchant->id)->whereIn('status', [Live::DRAFT, Live::LIVE])->latest('id')->first()
            ?? Live::create([
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
                'name' => 'Mon live du '.now($merchant->company?->timezone ?: config('app.timezone'))->translatedFormat('d F'),
                'status' => Live::DRAFT,
                'created_by' => $user->id,
            ]);
    }

    /**
     * Produits du live, dans l'ordre : codes A1…A9, puis B1… (une carte par lettre).
     *
     * Un même produit peut revenir plusieurs fois avec une variante différente (taille, couleur) : chaque
     * variante a son code.
     *
     * @param  list<array{product_id: int, variant?: ?string, price?: ?int, quantity?: ?int}>  $rows
     */
    public function setItems(Live $live, array $rows, ?string $name = null): Live
    {
        abort_if($live->status === Live::ENDED, 422, 'Ce live est terminé.');
        $perCard = (int) $this->settings()['items_per_card'];
        $products = Product::forCompany($live->company_id)->where('merchant_id', $live->merchant_id)->with('levels')
            ->findMany(array_column($rows, 'product_id'))->keyBy('id');

        DB::transaction(function () use ($live, $rows, $products, $perCard, $name) {
            $key = fn ($productId, $variant) => $productId.'|'.mb_strtolower(trim((string) $variant));
            $existing = $live->items()->get()->keyBy(fn (LiveItem $i) => $key($i->product_id, $i->variant));
            $keep = [];
            $seen = [];
            $position = 0;
            // Produits retirés mais déjà commandés : ils gardent leur code, les autres ne le prennent pas
            $wanted = collect($rows)->map(fn ($r) => $key($r['product_id'], $r['variant'] ?? null))->flip();
            $taken = $existing->reject(fn ($i, $k) => $wanted->has($k))->filter(fn (LiveItem $i) => $i->orders()->exists())->pluck('code')->all();
            $slot = 0;
            foreach ($rows as $row) {
                $product = $products->get($row['product_id']) ?? throw new BusinessRuleException('Produit introuvable.', 'items');
                $variant = trim((string) ($row['variant'] ?? '')) ?: null;
                $k = $key($product->id, $variant);
                if (isset($seen[$k])) {
                    throw new BusinessRuleException("{$product->name} : deux fois la même variante.", 'items');
                }
                $seen[$k] = true;
                do {
                    $code = chr(65 + intdiv($slot, $perCard)).(($slot % $perCard) + 1);
                    $slot++;
                } while (in_array($code, $taken, true));
                $item = $existing->get($k) ?? new LiveItem(['live_id' => $live->id, 'product_id' => $product->id, 'sold' => 0]);
                $stock = $product->levels->isNotEmpty() ? (int) $product->levels->sum(fn ($l) => $l->available()) : null;
                $item->fill([
                    'code' => 'T'.$position, // code provisoire : évite les doublons pendant la renumérotation
                    'name' => $product->name,
                    'variant' => $variant ? mb_substr($variant, 0, 40) : null,
                    'price' => max(0, (int) ($row['price'] ?? $item->price ?? $product->price ?? 0)),
                    'quantity' => max(1, (int) ($row['quantity'] ?? $item->quantity ?? $stock ?? 1)),
                    'position' => $position,
                ])->save();
                $keep[$item->id] = $code;
                $position++;
            }
            // Les produits retirés du live disparaissent s'ils n'ont pas de commande
            $live->items()->whereNotIn('id', array_keys($keep))->whereDoesntHave('orders')->delete();
            foreach ($keep as $id => $code) {
                LiveItem::query()->whereKey($id)->update(['code' => $code]);
            }
            if ($name !== null && trim($name) !== '') {
                $live->forceFill(['name' => mb_substr(trim($name), 0, 120)])->save();
            }
        });

        return $live->refresh()->load('items.product');
    }

    /** Empreinte des produits du live (codes, variantes, prix, quantités) : l'étiquette correspond à cette liste */
    public function labelSign(Live $live): string
    {
        return sha1($live->items()->orderBy('position')->get(['code', 'variant', 'price', 'quantity'])
            ->map(fn (LiveItem $i) => "{$i->code}|{$i->variant}|{$i->price}|{$i->quantity}")->implode(';'));
    }

    /** Étiquette téléchargée et épinglée (« C'est fait ») pour les produits actuels */
    public function markLabelReady(Live $live): Live
    {
        abort_if($live->status === Live::ENDED, 422, 'Ce live est terminé.');
        abort_unless($live->items()->exists(), 422, 'Choisissez d\'abord les produits du live.');
        $live->forceFill(['label_ready_sign' => $this->labelSign($live)])->save();

        return $live;
    }

    public function labelReady(Live $live): bool
    {
        return $live->label_ready_sign !== null && hash_equals($live->label_ready_sign, $this->labelSign($live));
    }

    /**
     * Reprendre un live passé : ses produits (encore au catalogue), leur ordre, leurs prix et leurs quantités
     * remplacent ceux du live en préparation.
     */
    public function copyFrom(Live $draft, Live $past): Live
    {
        abort_unless($draft->status === Live::DRAFT, 422, 'Le live a déjà commencé.');
        abort_unless($past->merchant_id === $draft->merchant_id && $past->id !== $draft->id, 404);
        $active = Product::forCompany($draft->company_id)->where('merchant_id', $draft->merchant_id)->where('is_active', true)->pluck('id')->flip();
        $rows = $past->items()->orderBy('position')->get()
            ->filter(fn (LiveItem $i) => $i->product_id !== null && $active->has($i->product_id))
            ->map(fn (LiveItem $i) => ['product_id' => $i->product_id, 'variant' => $i->variant, 'price' => $i->price, 'quantity' => $i->quantity])
            ->values()->all();
        abort_if($rows === [], 422, 'Les produits de ce live ne sont plus dans votre catalogue.');

        return $this->setItems($draft, $rows);
    }

    /**
     * Fiche produit par l'IA à partir d'une photo. Une fiche = un produit ; reprendre la photo avec le même jeton
     * ne compte pas en plus jusqu'au nombre de reprises gratuites.
     *
     * @return array<string, mixed>
     */
    public function recognize(Live $live, Merchant $merchant, UploadedFile $photo, ?string $token): array
    {
        $s = $this->settings();
        $card = $token ? LiveAiCard::forCompany($merchant->company_id)->where('merchant_id', $merchant->id)->where('token', $token)->first() : null;

        if ($card !== null) {
            if ($card->attempts > (int) $s['retakes']) {
                throw new BusinessRuleException('Vous avez déjà repris cette photo plusieurs fois : remplissez la fiche vous-même ou commencez un nouveau produit.');
            }
        } else {
            $source = $this->cardSource($live, $merchant);
            $today = LiveAiCard::forCompany($merchant->company_id)->where('merchant_id', $merchant->id)->where('created_at', '>=', now()->startOfDay())->count();
            if ($today >= (int) $s['cards_per_day']) {
                throw new BusinessRuleException('Limite de fiches de la journée atteinte. Réessayez demain.');
            }
            if ($this->platformCostThisMonth() >= (int) $s['monthly_ai_cap'] * 1000) {
                throw new BusinessRuleException('L\'assistant est momentanément indisponible. Remplissez la fiche vous-même.');
            }
            $card = new LiveAiCard([
                'company_id' => $merchant->company_id, 'merchant_id' => $merchant->id, 'live_id' => $live->id,
                'token' => Str::random(32), 'source' => $source, 'attempts' => 0,
            ]);
        }

        $result = $this->recognizer->recognize($photo);

        DB::transaction(function () use ($card, $result, $live, $merchant) {
            $isNew = ! $card->exists;
            $card->attempts++;
            $card->cost_millis += $result['cost_millis'];
            $card->save();
            if ($isNew) {
                if ($card->source === 'pack') {
                    Merchant::query()->whereKey($merchant->id)->where('live_extra_cards', '>', 0)->decrement('live_extra_cards');
                }
                $live->increment('ai_cards_used');
            }
        });

        return [
            'token' => $card->token,
            'name' => $result['name'],
            'description' => $result['description'],
            'category' => $result['category'],
            'price_range' => $this->priceRange($result['category']),
            'cards' => $this->cardsLeft($live->refresh(), $merchant->refresh()),
        ];
    }

    /** D'où vient la prochaine fiche IA : comprise dans le live, le forfait, ou un pack acheté */
    private function cardSource(Live $live, Merchant $merchant): string
    {
        $s = $this->settings();
        $includedInLive = $this->monthlyActive($merchant) ? 0 : (int) $s['cards_per_live'];
        $usedInLive = LiveAiCard::forCompany($live->company_id)->where('live_id', $live->id)->where('source', 'live')->count();

        return match (true) {
            $this->monthlyActive($merchant) && $this->monthlyCardsUsed($merchant) < (int) $s['cards_per_month'] => 'monthly',
            $usedInLive < $includedInLive => 'live',
            $merchant->live_extra_cards > 0 => 'pack',
            default => throw new BusinessRuleException('Plus de fiches IA. Rechargez un pack de commandes (fiches IA incluses), ou remplissez la fiche vous-même.', 'cards'),
        };
    }

    /** @return array{used: int, left: int} */
    public function cardsLeft(Live $live, Merchant $merchant): array
    {
        $s = $this->settings();
        $used = (int) $live->ai_cards_used;
        if ($this->monthlyActive($merchant)) {
            return ['used' => $used, 'left' => max(0, $s['cards_per_month'] - $this->monthlyCardsUsed($merchant)) + (int) $merchant->live_extra_cards];
        }
        $included = (int) $s['cards_per_live'];
        $usedInLive = LiveAiCard::forCompany($live->company_id)->where('live_id', $live->id)->where('source', 'live')->count();

        return ['used' => $used, 'left' => max(0, $included - $usedInLive) + (int) $merchant->live_extra_cards];
    }

    /**
     * Fourchette de prix vendus pour cette catégorie dans les boutiques Jibiat (toutes entreprises, anonyme), seulement
     * avec assez de ventes ; sinon null.
     *
     * @return array{min: int, max: int, sales: int}|null
     */
    public function priceRange(?string $category): ?array
    {
        if ($category === null || $category === '') {
            return null;
        }
        $prices = OrderItem::query()
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('products.category', $category)
            ->where('order_items.unit_price', '>', 0)
            ->latest('order_items.id')->limit(500)
            ->pluck('order_items.unit_price')->map(fn ($p) => (int) $p)->sort()->values();
        if ($prices->count() < (int) $this->settings()['min_sales_range']) {
            return null;
        }
        $at = fn (float $q) => $prices[(int) floor($q * ($prices->count() - 1))];

        return ['min' => (int) (round($at(0.25) / 500) * 500), 'max' => (int) (round($at(0.75) / 500) * 500), 'sales' => $prices->count()];
    }

    /** Produit enregistré dans le catalogue (fiche IA ou à la main) avec sa photo et son stock */
    /** Photo d'un produit du catalogue (obligatoire pour la carte du live), l'ancienne est remplacée */
    public function setProductPhoto(Merchant $merchant, Product $product, UploadedFile $photo): Product
    {
        if ($product->merchant_id !== $merchant->id) {
            throw new BusinessRuleException('Ce produit n\'est pas dans votre catalogue.');
        }
        $old = $product->photo_path;
        $product->forceFill(['photo_path' => $photo->store("products/merchant-{$merchant->id}", 'local')])->save();
        if ($old && $old !== $product->photo_path) {
            Storage::disk('local')->delete($old);
        }

        return $product;
    }

    public function createProduct(Merchant $merchant, User $user, array $data, ?UploadedFile $photo): Product
    {
        return DB::transaction(function () use ($merchant, $user, $data, $photo) {
            $product = Product::create([
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'category' => $data['category'] ?? null,
                'price' => (int) $data['price'],
                'is_active' => true,
                'shop_visible' => (bool) ($data['keep_in_catalog'] ?? true),
            ]);
            if ($photo) {
                $product->forceFill(['photo_path' => $photo->store("products/merchant-{$merchant->id}", 'local')])->save();
            }
            if (($quantity = (int) ($data['quantity'] ?? 0)) > 0) {
                $this->stock->receive($user, $product, $this->stock->location($merchant), $quantity, 'Ajouté pour un live');
            }

            return $product;
        });
    }

    // ── Démarrage, frais ──────────────────────────────────────────────────────────────────────────

    /**
     * Comment le prochain live sera payé : gratuit (lives payants éteints), offert par l'agence (elle paie ses
     * commandes), illimité 30 jours en cours, sinon à la commande, retirées du solde à la fin du live.
     */
    public function nextPlan(Merchant $merchant): string
    {
        return match (true) {
            ! $this->settings()['paid'] => 'free',
            (bool) $merchant->company?->live_offered => 'offered',
            $this->monthlyActive($merchant) => 'monthly',
            default => 'orders',
        };
    }

    private function giveWelcomeCards(Merchant $merchant): void
    {
        $cards = (int) $this->settings()['welcome_cards'];
        if ($cards <= 0 || $merchant->live_welcome_cards_at !== null) {
            return;
        }
        $merchant->forceFill(['live_welcome_cards_at' => now(), 'live_extra_cards' => (int) $merchant->live_extra_cards + $cards])->save();
    }

    /** L'e-commerçant paie lui-même en ligne (PayDunya) : sinon le montant est retenu sur ses reversements */
    public function paysOnline(Merchant $merchant): bool
    {
        return PayDunya::configured() && ! $merchant->company?->live_offered;
    }

    /**
     * Démarre le live. Live payé à l'unité et paiement en ligne : seulement avec le paiement PayDunya confirmé.
     */
    public function start(Live $live, User $user, ?LivePayment $payment = null): Live
    {
        $this->ensureEnabled($live->loadMissing('merchant.company')->merchant?->company);
        if ($live->status !== Live::DRAFT) {
            return $live;
        }
        if ($live->items()->count() === 0) {
            throw new BusinessRuleException('Choisissez au moins un produit pour votre live.', 'items');
        }
        $merchant = $live->merchant()->with('company')->firstOrFail();
        $s = $this->settings();

        // Ancien paiement d'un live à l'unité (avant les paliers) : le live démarre, déjà payé
        $plan = $payment !== null ? 'single' : $this->nextPlan($merchant);
        if ($plan === 'orders' && ! $this->canStart($merchant)) {
            throw new BusinessRuleException('Il vous faut au moins '.(int) $s['min_orders'].' commandes dans votre solde pour démarrer. Rechargez un pack.', 'payment');
        }

        return DB::transaction(function () use ($live, $merchant, $user, $s, $plan, $payment) {
            $included = $plan === 'monthly' ? 0 : (int) $s['cards_per_live'];
            if ($plan === 'single') {
                $this->charge($merchant, $user, 'live', "Live « {$live->name} »", (int) $payment->amount, (int) $s['cards_per_live'], $live, $payment);
            }
            $live->forceFill(['status' => Live::LIVE, 'plan' => $plan, 'ai_cards_included' => $included, 'started_at' => now()])->save();

            return $live;
        });
    }

    public function subscribeMonthly(Merchant $merchant, User $user, ?LivePayment $payment = null): Merchant
    {
        $this->ensureEnabled($merchant->loadMissing('company')->company);
        if ($payment === null && $this->paysOnline($merchant)) {
            throw new BusinessRuleException('Payez votre forfait pour l\'activer.', 'payment');
        }
        if ($this->monthlyActive($merchant) && $payment === null) {
            throw new BusinessRuleException('Votre forfait live est déjà en cours.');
        }
        $s = $this->settings();
        DB::transaction(function () use ($merchant, $user, $s, $payment) {
            $this->charge($merchant, $user, 'monthly', 'Illimité 30 jours (lives)', $payment?->amount ?? (int) $s['price_month'], (int) $s['cards_per_month'], null, $payment);
            // Forfait payé alors qu'un autre court encore : les 30 jours s'ajoutent
            $from = $this->monthlyActive($merchant) ? $merchant->live_plan_until : now();
            $merchant->forceFill(['live_plan_until' => $from->copy()->addDays(30)])->save();
        });

        return $merchant->refresh();
    }

    public function buyPack(Merchant $merchant, User $user, ?LivePayment $payment = null): Merchant
    {
        $this->ensureEnabled($merchant->loadMissing('company')->company);
        if ($payment === null && $this->paysOnline($merchant)) {
            throw new BusinessRuleException('Payez vos fiches pour les ajouter.', 'payment');
        }
        $s = $this->settings();
        DB::transaction(function () use ($merchant, $user, $s, $payment) {
            $this->charge($merchant, $user, 'pack', "{$s['pack_cards']} fiches produit IA", $payment?->amount ?? (int) $s['pack_price'], (int) $s['pack_cards'], null, $payment);
            $merchant->increment('live_extra_cards', (int) $s['pack_cards']);
        });

        return $merchant->refresh();
    }

    /**
     * Pack de commandes en live (fiches IA incluses) : payé en ligne, ou retenu sur le prochain reversement sans
     * paiement en ligne. Les commandes et les fiches s'ajoutent au solde (une dette d'un gros live est d'abord soldée).
     */
    public function buyOrders(Merchant $merchant, User $user, ?int $index, ?LivePayment $payment = null): Merchant
    {
        $this->ensureEnabled($merchant->loadMissing('company')->company);
        if ($payment === null && $this->paysOnline($merchant)) {
            throw new BusinessRuleException('Payez votre pack pour l\'ajouter.', 'payment');
        }
        // Payé en ligne : le contenu du pack au moment du paiement (les prix ont pu changer depuis)
        $pack = $payment !== null
            ? ['orders' => (int) $payment->orders, 'cards' => (int) $payment->cards, 'price' => (int) $payment->amount]
            : $this->pack((int) $index);
        $orders = $pack['orders'];
        $cards = $pack['cards'];
        DB::transaction(function () use ($merchant, $user, $pack, $orders, $cards, $payment) {
            $this->charge($merchant, $user, 'orders', "Pack de {$orders} commandes en live", $pack['price'], $cards, null, $payment);
            Merchant::withoutGlobalScopes()->whereKey($merchant->id)->update([
                'live_order_credits' => DB::raw('live_order_credits + '.(int) $orders),
                'live_extra_cards' => DB::raw('live_extra_cards + '.(int) $cards),
            ]);
        });

        return $merchant->refresh();
    }

    /**
     * Frais d'un pack, de l'illimité ou des commandes d'un live hors solde. Payé en ligne (PayDunya) : Jibiat a reçu
     * le montant, la part de l'agence va sur son crédit (déduit de ses factures). Sinon retenu sur les reversements
     * de l'e-commerçant, ou offert par l'agence (facturé à l'agence).
     */
    private function charge(Merchant $merchant, ?User $user, string $kind, string $label, int $amount, int $cards, ?Live $live = null, ?LivePayment $payment = null): LiveCharge
    {
        $offered = $payment === null && (bool) $merchant->company?->live_offered;
        if (! $offered && $payment === null && $amount > 0) {
            MerchantLedgerEntry::create([
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
                'type' => LedgerEntryType::LiveFee,
                'amount' => -$amount,
                'description' => $label,
                'created_by' => $user?->id,
            ]);
        }
        $share = $offered ? 0 : (int) $this->settings()['agency_share'];

        $charge = LiveCharge::create([
            'company_id' => $merchant->company_id,
            'merchant_id' => $merchant->id,
            'live_id' => $live?->id,
            'kind' => $kind,
            'label' => $label,
            'amount' => $amount,
            'platform_amount' => (int) round($amount * (100 - $share) / 100),
            'offered_by_company' => $offered,
            'cards' => $cards,
            'paid_via' => $payment !== null ? 'paydunya' : 'ledger',
        ]);

        if ($payment !== null) {
            $payment->forceFill(['live_charge_id' => $charge->id])->save();
            $agencyShare = $charge->amount - $charge->platform_amount;
            if ($agencyShare > 0) {
                PlatformCredit::create([
                    'company_id' => $merchant->company_id,
                    'amount' => $agencyShare,
                    'reason' => PlatformCredit::EARNED,
                    'label' => mb_substr("{$merchant->business_name} · {$label}", 0, 190),
                    'live_payment_id' => $payment?->id,
                ]);
            }
        }

        return $charge;
    }

    // ── Pendant le live ───────────────────────────────────────────────────────────────────────────

    /**
     * Commande prise pendant le live : course créée chez l'agence, ou liste d'attente si le produit est épuisé.
     *
     * @param  array{code: string, quantity?: int, recipient_name: string, recipient_phone: string, delivery_zone_id: int, delivery_address?: ?string}  $data
     */
    public function addOrder(Live $live, User $user, array $data): LiveOrder
    {
        $code = strtoupper(preg_replace('/\s+/', '', $data['code']));
        // Live à un seul produit : le client écrit « JE PRENDS »
        if (in_array($code, ['JEPRENDS', 'JEPREND'], true) && $live->items()->count() === 1) {
            $code = $live->items()->value('code');
        }

        return $this->addCart($live, $user, [...$data, 'items' => [['code' => $code, 'quantity' => $data['quantity'] ?? 1]]])[0];
    }

    /**
     * Commande de plusieurs articles (panier WhatsApp) : une seule course chez l'agence pour les articles disponibles,
     * liste d'attente pour ceux qui sont épuisés. Une ligne de commande du live par article.
     *
     * @param  array{items: list<array{code: string, quantity?: int}>, recipient_name: string, recipient_phone: string, delivery_zone_id: int, delivery_address?: ?string, source?: string}  $data
     * @return list<LiveOrder>
     */
    public function addCart(Live $live, User $user, array $data): array
    {
        if ($live->status !== Live::LIVE) {
            throw new BusinessRuleException('Démarrez le live pour enregistrer des commandes.');
        }

        $created = null;
        $lines = DB::transaction(function () use ($live, $user, $data, &$created) {
            $phone = PhoneNumber::normalize($data['recipient_phone']) ?? $data['recipient_phone'];
            $source = $data['source'] ?? 'manual';
            $lines = [];
            foreach ($data['items'] as $line) {
                $code = strtoupper(preg_replace('/\s+/', '', $line['code']));
                $item = LiveItem::query()->where('live_id', $live->id)->where('code', $code)->lockForUpdate()->first()
                    ?? throw new BusinessRuleException("Le code {$code} n'existe pas dans ce live.", 'code');
                // Même article demandé deux fois : une seule ligne, quantités additionnées
                $quantity = max(1, (int) ($line['quantity'] ?? 1)) + ($lines[$item->id][1] ?? 0);
                $lines[$item->id] = [$item, $quantity];
            }
            $lines = array_values($lines);

            $available = array_values(array_filter($lines, fn ($l) => $l[0]->remaining() >= $l[1]));
            $availableIds = array_map(fn ($l) => $l[0]->id, $available);
            $order = null;
            if ($available !== []) {
                $merchant = $live->merchant()->firstOrFail();
                $order = $this->orders->create($user, $merchant, [
                    'recipient_name' => $data['recipient_name'],
                    'recipient_phone' => $phone,
                    'delivery_zone_id' => $data['delivery_zone_id'],
                    'delivery_address' => $data['delivery_address'] ?? null,
                    'merchant_note' => "Live « {$live->name} »",
                    'items' => array_map(function ($l) {
                        [$item, $quantity] = $l;
                        $product = $item->product;
                        $tracked = $product && $product->levels()->exists()
                            && (int) $product->levels()->get()->sum(fn ($level) => $level->available()) >= $quantity;

                        return ['product_id' => $tracked ? $product->id : null, 'label' => $item->label(), 'quantity' => $quantity, 'unit_price' => $item->price];
                    }, $available),
                ], 'live');
                $created = $order;
            }

            return array_map(function ($l) use ($live, $data, $phone, $source, $order, $availableIds) {
                [$item, $quantity] = $l;
                $ordered = $order !== null && in_array($item->id, $availableIds, true);
                if ($ordered) {
                    $item->increment('sold', $quantity);
                }

                return LiveOrder::create([
                    'live_id' => $live->id, 'live_item_id' => $item->id, 'order_id' => $ordered ? $order->id : null,
                    'customer_name' => $data['recipient_name'], 'customer_phone' => $phone, 'quantity' => $quantity,
                    'status' => $ordered ? LiveOrder::ORDERED : LiveOrder::WAITING, 'source' => $source,
                ]);
            }, $lines);
        });

        // Commande prise sans la vendeuse (WhatsApp automatique, lien du live) : elle est prévenue tout de suite
        if ($created !== null && ($data['source'] ?? 'manual') !== 'manual') {
            $this->notifyMerchant($live, $created, $data['recipient_name'], $lines);
        }

        return $lines;
    }

    /** @param  list<LiveOrder>  $lines */
    private function notifyMerchant(Live $live, Order $order, string $customer, array $lines): void
    {
        $users = User::forCompany($live->company_id)->where('merchant_id', $live->merchant_id)->where('status', 'active')->get();
        if ($users->isEmpty()) {
            return;
        }
        $items = collect($lines)->where('status', LiveOrder::ORDERED)
            ->map(fn (LiveOrder $o) => ($o->quantity > 1 ? "{$o->quantity} × " : '').LiveItem::find($o->live_item_id)?->code)->implode(', ');
        Notification::send($users, new LiveOrderReceived($order, $live, $customer, $items, $this->ordersOf($live)));
    }

    public function end(Live $live): Live
    {
        if ($live->status === Live::LIVE) {
            $live->forceFill(['status' => Live::ENDED, 'ended_at' => now()])->save();
            $this->bill($live);
        }

        return $live->refresh();
    }

    /**
     * Fin du live : ses commandes sont comptées (même annulées ensuite) et retirées du solde, les offertes d'abord.
     * Payé en ligne : le solde peut passer sous zéro (le live suivant attend une recharge, un live en cours n'est
     * jamais coupé). Sans paiement en ligne : les commandes au-delà du solde sont retenues sur le reversement, au
     * prix du petit pack. Offert par l'agence : elle paie ses commandes à ce prix. Une seule fois par live.
     */
    public function bill(Live $live): void
    {
        DB::transaction(function () use ($live) {
            $live = Live::withoutGlobalScopes()->lockForUpdate()->findOrFail($live->id);
            if ($live->billed_at !== null) {
                return;
            }
            $orders = $this->ordersOf($live);
            $offered = 0;
            $price = 0;
            if (in_array($live->plan, self::COUNTED, true) && $orders > 0) {
                $merchant = Merchant::withoutGlobalScopes()->with('company')->lockForUpdate()->findOrFail($live->merchant_id);
                $user = User::withoutGlobalScopes()->find($live->created_by);
                $label = "Live « {$live->name} » · {$orders} commande".($orders > 1 ? 's' : '');
                if ($live->plan === 'offered') {
                    $price = $orders * $this->unitPrice();
                } else {
                    $offered = min($orders, $this->freeLeft($merchant));
                    $rest = $orders - $offered;
                    $credits = (int) $merchant->live_order_credits;
                    // Sans paiement en ligne : ce que le solde ne couvre pas est retenu sur le reversement
                    $uncovered = $this->paysOnline($merchant) ? 0 : max(0, $rest - max(0, $credits));
                    $price = $uncovered * $this->unitPrice();
                    $merchant->forceFill([
                        'live_orders_used' => (int) $merchant->live_orders_used + $offered,
                        'live_order_credits' => $credits - ($rest - $uncovered),
                    ])->save();
                }
                if ($price > 0) {
                    $this->charge($merchant, $user, 'live', $label, $price, 0, $live);
                }
            }
            $live->forceFill(['billed_orders' => $orders, 'billed_offered' => $offered, 'billed_amount' => $price, 'billed_at' => now()])->save();
        });
    }

    /**
     * Pendant le live : commandes comptées, combien sont offertes, combien viennent du solde et ce qu'il en restera.
     * Null quand le live n'est pas compté (gratuit, illimité 30 jours).
     *
     * @return array<string, mixed>|null
     */
    public function progress(Live $live): ?array
    {
        if (! in_array($live->plan, self::COUNTED, true)) {
            return null;
        }
        $billed = $live->billed_at !== null;
        $orders = $billed ? (int) $live->billed_orders : $this->ordersOf($live);
        $merchant = $live->relationLoaded('merchant') ? $live->merchant : Merchant::withoutGlobalScopes()->find($live->merchant_id);
        $byAgency = $live->plan === 'offered';
        $offered = $billed ? (int) $live->billed_offered : ($byAgency ? 0 : min($orders, $this->freeLeft($merchant)));

        return [
            'orders' => $orders,
            'offered' => $offered,
            'from_balance' => $byAgency ? 0 : $orders - $offered,
            // Solde après ce live (déjà retiré une fois le live compté)
            'left' => $byAgency ? null : ($billed ? $this->ordersLeft($merchant) : $this->ordersLeft($merchant) - $orders),
            'amount' => $billed ? (int) $live->billed_amount : null,
            'billed' => $billed,
            'by_agency' => $byAgency,
        ];
    }

    /** Lives restés ouverts plus de MAX_HOURS heures : fermés et comptés (live oublié) */
    public function closeStale(): int
    {
        $stale = Live::withoutGlobalScopes()->where('status', Live::LIVE)->where('started_at', '<', now()->subHours(self::MAX_HOURS))->get();
        $stale->each(fn (Live $live) => $this->end($live));

        return $stale->count();
    }

    /** Ancienne recharge du crédit live (avant les packs), payée après le changement : convertie en commandes */
    public function addCredit(Merchant $merchant, LivePayment $payment): Merchant
    {
        $orders = (int) ceil((int) $payment->amount / max(1, $this->unitPrice()));
        $merchant->forceFill(['live_order_credits' => (int) $merchant->live_order_credits + $orders])->save();

        return $merchant;
    }

    /**
     * Écran du live : produits (reste), commandes, conseils calculés (sans IA), clients à risque.
     *
     * @return array<string, mixed>
     */
    public function board(Live $live): array
    {
        $s = $this->settings();
        $live->load(['items.product', 'orders' => fn ($q) => $q->latest('id')->with(['item:id,code,name,variant,price',
            'order' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'tracking_code', 'status', 'cod_amount', 'delivery_zone_id', 'delivery_address')->with('deliveryZone:id,name')])]);
        $orders = $live->orders;
        $ordered = $orders->where('status', LiveOrder::ORDERED);
        $now = now();

        $advices = [];
        foreach ($live->items as $item) {
            $own = $ordered->where('live_item_id', $item->id);
            $remaining = $item->remaining();
            if ($remaining === 0) {
                $advices[] = ['level' => 'alert', 'code' => $item->code, 'text' => "{$item->code} épuisé. Annoncez-le."];
            } elseif ($remaining <= (int) $s['low_stock'] && $own->isNotEmpty()) {
                $advices[] = ['level' => 'info', 'code' => $item->code, 'text' => "{$item->code} : il en reste {$remaining}. Dites-le !"];
            }
            $recent = $own->filter(fn ($o) => $o->created_at->gte($now->copy()->subMinutes(5)))->count();
            if ($recent >= 3) {
                $advices[] = ['level' => 'good', 'code' => $item->code, 'text' => "{$item->code} : {$recent} commandes en 5 min. Ça marche !"];
            }
        }
        // Un seul produit « qui dort » : celui sans commande depuis le plus longtemps
        if ($live->status === Live::LIVE && $live->started_at && $live->started_at->lte($now->copy()->subMinutes((int) $s['idle_minutes']))) {
            $idle = $live->items->filter(fn ($i) => $i->remaining() > 0)
                ->map(fn ($i) => ['item' => $i, 'last' => $ordered->where('live_item_id', $i->id)->max('created_at') ?? $live->started_at])
                ->filter(fn ($r) => $r['last']->lte($now->copy()->subMinutes((int) $s['idle_minutes'])))
                ->sortBy('last')->first();
            if ($idle) {
                $advices[] = ['level' => 'info', 'code' => $idle['item']->code, 'text' => "{$idle['item']->code} : rien depuis {$s['idle_minutes']} min. Faites une promo."];
            }
        }

        // Clients qui ont souvent refusé leur colis chez cette entreprise
        $phones = $orders->pluck('customer_phone')->unique()->values();
        $refusals = $phones->isEmpty() ? collect() : Order::forCompany($live->company_id)->whereIn('recipient_phone', $phones)
            ->whereIn('status', self::REFUSED)->selectRaw('recipient_phone, COUNT(*) AS n')->groupBy('recipient_phone')->pluck('n', 'recipient_phone');

        return [
            'live' => $this->present($live),
            'public_url' => $live->publicUrl(),
            'items' => $live->items->map(fn (LiveItem $i) => [
                'id' => $i->id, 'product_id' => $i->product_id, 'code' => $i->code, 'name' => $i->name, 'variant' => $i->variant,
                'label' => $i->label(), 'price' => $i->price, 'quantity' => $i->quantity,
                'sold' => $i->sold, 'remaining' => $i->remaining(), 'photo_url' => $i->product?->photoUrl(),
            ])->values(),
            'orders' => $orders->map(fn (LiveOrder $o) => [
                'id' => $o->id, 'code' => $o->item?->code, 'name' => $o->item?->label(), 'customer_name' => $o->customer_name,
                'customer_phone' => $o->customer_phone, 'quantity' => $o->quantity, 'status' => $o->status, 'order_id' => $o->order_id,
                'source' => $o->source,
                'created_at' => $o->created_at,
                // La course chez l'agence : numéro, état, quartier, montant à encaisser
                'course' => $o->order ? [
                    'tracking_code' => $o->order->tracking_code, 'status' => $o->order->status->value, 'status_label' => $o->order->status->label(),
                    'zone' => $o->order->deliveryZone?->name, 'address' => $o->order->delivery_address, 'cod_amount' => (int) $o->order->cod_amount,
                ] : null,
                'refusals' => ($n = (int) ($refusals[$o->customer_phone] ?? 0)) >= (int) $s['risk_refusals'] ? $n : 0,
            ])->values(),
            'advices' => $advices,
            // Lives payés à la commande : commandes comptées, offertes, retirées du solde, solde restant
            'billing' => $this->progress($live),
            'totals' => [
                'orders' => $ordered->count(),
                'amount' => (int) $ordered->sum(fn ($o) => $o->quantity * ($o->item?->price ?? 0)),
                'waiting' => $orders->where('status', LiveOrder::WAITING)->count(),
            ],
        ];
    }

    /**
     * Bilan après le live : ventes, produits, livraisons, meilleur moment, actions proposées.
     *
     * @return array<string, mixed>
     */
    public function summary(Live $live): array
    {
        $board = $this->board($live);
        $ordered = $live->orders->where('status', LiveOrder::ORDERED);
        $orderIds = $ordered->pluck('order_id')->filter();
        $statuses = Order::forCompany($live->company_id)->whereKey($orderIds)->pluck('status')->map(fn ($s) => $s->value);
        $start = $live->started_at;
        $byMinute = $start ? $ordered->groupBy(fn ($o) => intdiv(max(0, (int) $start->diffInMinutes($o->created_at)), 5) * 5)->map->count() : collect();
        $peak = $byMinute->sortDesc()->keys()->first();

        return [
            ...$board,
            'duration_minutes' => $start ? (int) $start->diffInMinutes($live->ended_at ?? now()) : 0,
            'deliveries' => [
                'created' => $orderIds->count(),
                'delivered' => $statuses->filter(fn ($s) => $s === OrderStatus::Delivered->value)->count(),
                'refused' => $statuses->filter(fn ($s) => in_array($s, array_map(fn ($x) => $x->value, self::REFUSED), true))->count(),
            ],
            'best_item' => collect($board['items'])->sortByDesc(fn ($i) => $i['sold'] * $i['price'])->first(),
            'peak_minute' => $peak,
            'new_customers' => $ordered->pluck('customer_phone')->unique()->filter(fn ($p) => ! Order::forCompany($live->company_id)
                ->where('merchant_id', $live->merchant_id)->where('recipient_phone', $p)->where('created_at', '<', $live->started_at ?? now())->exists())->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function present(Live $live): array
    {
        return [
            'id' => $live->id, 'name' => $live->name, 'status' => $live->status, 'plan' => $live->plan,
            'started_at' => $live->started_at, 'ended_at' => $live->ended_at,
            'ai_cards_used' => $live->ai_cards_used, 'items_count' => $live->items_count ?? $live->items()->count(),
            // Compté à la fin : commandes, dont offertes, et montant retenu hors solde
            'billed' => $live->billed_at ? ['orders' => $live->billed_orders, 'offered' => $live->billed_offered, 'amount' => $live->billed_amount] : null,
        ];
    }

    /**
     * Chiffres des lives passés de l'e-commerçante : nombre de lives et de commandes, article le plus commandé,
     * meilleure heure (heure de la journée qui a reçu le plus de commandes).
     *
     * @return array{lives: int, orders: int, top_item: ?array{name: string, quantity: int}, best_hour: ?int}
     */
    public function insights(Merchant $merchant): array
    {
        $lives = Live::forCompany($merchant->company_id)->where('merchant_id', $merchant->id)->where('status', Live::ENDED)->pluck('id');
        $orders = LiveOrder::query()->whereIn('live_id', $lives)->with('item:id,name')->get(['id', 'live_item_id', 'quantity', 'created_at']);
        $top = $orders->groupBy(fn (LiveOrder $o) => $o->item?->name)->filter(fn ($g, $name) => $name !== '')
            ->map(fn ($g) => (int) $g->sum('quantity'))->sortDesc();
        $tz = $merchant->company?->timezone ?: config('app.timezone');
        $hours = $orders->countBy(fn (LiveOrder $o) => (int) $o->created_at->copy()->setTimezone($tz)->format('G'))->sortDesc();

        return [
            'lives' => $lives->count(),
            'orders' => $orders->count(),
            'top_item' => $top->isEmpty() ? null : ['name' => (string) $top->keys()->first(), 'quantity' => (int) $top->first()],
            'best_hour' => $hours->isEmpty() ? null : (int) $hours->keys()->first(),
        ];
    }

    // ── Plateforme ────────────────────────────────────────────────────────────────────────────────

    /**
     * Part de Jibiat à facturer à l'entreprise : frais pas encore facturés, jusqu'à la fin de la période.
     *
     * @return array{amount: int, lines: list<array<string, mixed>>, ids: list<int>}
     */
    public function billable(Company $company, CarbonImmutable $last): array
    {
        // Payés en ligne par les e-commerçants : rien à facturer à l'agence (sa part est sur son crédit)
        $charges = LiveCharge::forCompany($company->id)->whereNull('platform_invoice_id')->where('platform_amount', '>', 0)->whereNotIn('paid_via', ['paydunya', 'credit'])
            ->where('created_at', '<', $last->addDay()->startOfDay()->utc())->with('merchant:id,business_name')->get();
        $lines = $charges->groupBy('kind')->map(fn (Collection $group, string $kind) => [
            'kind' => $kind,
            'label' => match ($kind) {
                'live' => 'Outil live · '.$group->count().' live(s)',
                'orders' => 'Outil live · '.$group->count().' pack(s) de commandes',
                'monthly' => 'Outil live · '.$group->count().' illimité(s) 30 jours',
                default => 'Outil live · '.$group->count().' pack(s) de fiches IA',
            }.($group->contains('offered_by_company', true) ? ' (dont offerts par vous)' : ''),
            'count' => $group->count(),
            'amount' => (int) $group->sum('platform_amount'),
        ])->values()->all();

        return ['amount' => (int) $charges->sum('platform_amount'), 'lines' => $lines, 'ids' => $charges->modelKeys()];
    }

    public function platformCostThisMonth(): int
    {
        return (int) LiveAiCard::query()->withoutGlobalScopes()->where('created_at', '>=', now()->startOfMonth())->sum('cost_millis');
    }

    /** Tableau de suivi de la console @return array<string, mixed> */
    public function overview(): array
    {
        $since = now()->startOfMonth();
        $charges = LiveCharge::query()->withoutGlobalScopes()->where('created_at', '>=', $since)->get();
        $cards = LiveAiCard::query()->withoutGlobalScopes()->where('created_at', '>=', $since)->get(['cost_millis', 'merchant_id']);
        $lives = Live::query()->withoutGlobalScopes()->where('started_at', '>=', $since);
        $liveOrders = LiveOrder::query()->whereIn('live_id', (clone $lives)->select('id'))->where('status', LiveOrder::ORDERED);

        return [
            'lives' => (clone $lives)->count(),
            'merchants' => (clone $lives)->distinct()->count('merchant_id'),
            'orders' => (clone $liveOrders)->count(),
            'paid_by_merchants' => (int) $charges->where('offered_by_company', false)->sum('amount'),
            'platform_amount' => (int) $charges->sum('platform_amount'),
            'cards' => $cards->count(),
            'ai_cost' => (int) round($cards->sum('cost_millis') / 1000),
            'card_cost_avg' => $cards->isEmpty() ? null : (int) round($cards->avg('cost_millis') / 1000),
            'by_company' => Live::query()->withoutGlobalScopes()->where('started_at', '>=', $since)
                ->join('companies', 'companies.id', '=', 'lives.company_id')
                ->selectRaw('companies.id, companies.name, COUNT(lives.id) AS lives')->groupBy('companies.id', 'companies.name')
                ->orderByDesc('lives')->limit(20)->get(),
        ];
    }

    private function ensureEnabled(?Company $company): void
    {
        if (! $this->settings()['enabled'] || $company?->hasFeature(PlatformFeature::Live) === false) {
            throw new BusinessRuleException('L\'outil live n\'est pas disponible pour le moment.');
        }
    }
}

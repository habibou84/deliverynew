<?php

namespace App\Console\Commands;

use App\Enums\AssignmentType;
use App\Enums\FeePayer;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\StorageBillingType;
use App\Models\Company;
use App\Models\Courier;
use App\Models\Hub;
use App\Models\IncidentReason;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\PricingGrid;
use App\Models\PricingRule;
use App\Models\Product;
use App\Models\StorageContract;
use App\Models\User;
use App\Models\Zone;
use App\Services\CompanyProvisioner;
use App\Services\Connect\Directory;
use App\Services\Orders\OrderDispatcher;
use App\Services\Orders\OrderService;
use App\Services\Orders\OrderWorkflow;
use App\Services\Stock\StockKeeper;
use App\Support\Appearance;
use App\Support\LogoColors;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Décor de la vidéo « Deux colis, ça compte aussi » (docs/VIDEO-STOCKAGE.md) : trois entreprises de livraison dans
 * l'annuaire, avec leurs chiffres des 90 derniers jours ; chez la première (Baobab Express), un entrepôt, le stock
 * de l'e-commerçante Aminata Mode, son contrat de stockage et des commandes préparées à l'entrepôt (livrée, en
 * livraison, remise en stock, à préparer). Jamais en production ; aucun message ne part (numéros fictifs).
 */
class DemoStorage extends Command
{
    private const PASSWORD = 'password';

    /** Marque des entreprises créées ici : une entreprise réelle au même nom d'adresse n'est jamais reprise */
    private const EMAIL_DOMAIN = '@demo-stockage.test';

    protected $signature = 'demo:stockage {--commandes=0 : Nouvelles commandes d\'Aminata Mode à préparer à l\'entrepôt (0 à 10)}';

    protected $description = 'Crée ou remet en place les entreprises de démonstration de la vidéo du stockage (préproduction)';

    /** Entreprises de l'annuaire : adresse, nom, téléphone, phrase de présentation, courses d'historique, part livrée */
    private const COMPANIES = [
        ['baobab-express', 'Baobab Express', '+2252721000101',
            'Stockez chez nous : vos commandes sont préparées à notre entrepôt de Marcory et livrées le jour même partout à Abidjan.', 140, 0.94],
        ['lagune-colis', 'Lagune Colis', '+2252721000102',
            'Livraison à Abidjan et Bingerville, ramassage chaque matin, argent reversé chaque jour.', 85, 0.9],
        ['sika-livraison', 'Sika Livraison', '+2252721000103',
            'Petite équipe, grand soin : vos colis livrés avec un code de livraison et suivis en direct.', 60, 0.88],
    ];

    /** Produits d'Aminata Mode gardés à l'entrepôt : référence, nom, prix, quantité reçue */
    private const PRODUCTS = [
        ['AM-ROBE-WAX', 'Robe wax orange et bleu', 15000, 20],
        ['AM-ENSEMBLE', 'Ensemble pagne deux pièces', 18000, 12],
        ['AM-SAC-RAPHIA', 'Sac en raphia', 8000, 15],
        ['AM-BOUCLES', 'Boucles d\'oreilles dorées', 3500, 30],
    ];

    private const DESTINATIONS = ['Cocody', 'Yopougon', 'Marcory', 'Plateau', 'Abobo', 'Koumassi', 'Treichville', 'Adjamé', 'Port-Bouët'];

    private const RECIPIENTS = ['Kouadio Yves', 'Adjoua Marie', 'Konan Paul', 'Aya Sandrine', 'Bakary Cissé', 'Nadia Kacou', 'Eric Gnagne', 'Rokia Sylla', 'Prisca Amon'];

    private int $phoneSeq = 0;

    public function handle(OrderService $orders, OrderWorkflow $workflow, OrderDispatcher $dispatcher, StockKeeper $stock): int
    {
        if (app()->isProduction()) {
            $this->error('Réservé à la préproduction et aux postes de développement : jamais en production.');

            return self::FAILURE;
        }

        // Numéros fictifs : ni SMS, ni WhatsApp, ni notification ne partent
        Notification::fake();
        Bus::fake();
        mt_srand(2026);

        $companies = [];
        foreach (self::COMPANIES as $i => [$slug, $name, $phone, $pitch, $history, $success]) {
            $company = $this->company($slug, $name, $phone, $pitch);
            if ($company === null) {
                return self::FAILURE;
            }
            $zones = Zone::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('parent_id')->pluck('id', 'name');
            $this->pricing($company, $zones, 1000 + 250 * $i);
            $admin = $this->user($company, Role::Admin, 'Responsable '.$name, '07110001'.($i + 1).'0');
            $merchants = $this->historyMerchants($company, $zones, $i);
            $this->history($orders, $company, $merchants, $zones, $history, $success);
            $companies[$slug] = compact('company', 'zones', 'admin');
        }

        // Baobab Express : entrepôt, stock et commandes d'Aminata Mode
        ['company' => $baobab, 'zones' => $zones, 'admin' => $admin] = $companies['baobab-express'];
        $hub = Hub::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $baobab->id, 'name' => 'Entrepôt Baobab — Marcory'],
            ['zone_id' => $zones['Marcory'], 'address' => 'Zone 4, rue du Canal', 'landmark' => 'Portail vert, après la pharmacie', 'phone' => '0721000101', 'is_active' => true],
        );
        $this->user($baobab, Role::HubAgent, 'Mariam Bamba', '0711000141');
        $koffi = $this->courier($baobab, 'Koffi Yao', '0711000142', $zones, ['Marcory', 'Koumassi', 'Port-Bouët', 'Treichville', 'Yopougon']);
        $awa = $this->courier($baobab, 'Awa Koné', '0711000143', $zones, ['Cocody', 'Plateau', 'Adjamé', 'Abobo']);

        $aminata = $this->merchant($baobab, $zones, 'Aminata Mode', 'Aminata Touré', '0511000101', 'Cocody', 'Riviera 2, près du carrefour');
        $owner = $this->user($baobab, Role::MerchantOwner, 'Aminata Touré', '0511000101', $aminata);
        $products = $this->stock($stock, $admin, $aminata, $hub);

        StorageContract::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $baobab->id, 'merchant_id' => $aminata->id],
            ['hub_id' => $hub->id, 'billing_type' => StorageBillingType::PerOrder, 'price' => 300,
                'starts_on' => today()->startOfMonth()->subMonth(), 'ends_on' => null,
                'notes' => 'Stock déposé une fois ; retrait du stock sans frais en fin de contrat.'],
        );

        $warehouse = fn (Product $product, int $quantity, string $zone, int $n) => $orders->create($owner, $aminata, [
            'recipient_name' => self::RECIPIENTS[$n % count(self::RECIPIENTS)],
            'recipient_phone' => $this->fakePhone(),
            'delivery_zone_id' => $zones[$zone],
            'delivery_address' => 'Adresse de démonstration',
            'pickup_hub_id' => $hub->id,
            'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
            'fee_payer' => FeePayer::Recipient->value,
        ], 'api');

        $hasShowcase = Order::forCompany($baobab->id)->where('merchant_id', $aminata->id)->exists();
        if (! $hasShowcase) {
            // Livrée
            $delivered = $warehouse($products['AM-ROBE-WAX'], 1, 'Cocody', 0);
            $this->prepare($workflow, $admin, $delivered);
            $dispatcher->assign($admin, $delivered->fresh(), AssignmentType::Delivery, $awa);
            $workflow->transition($admin, $delivered->fresh(), OrderStatus::OutForDelivery);
            $workflow->transition($admin, $delivered->fresh(), OrderStatus::Delivered, ['collected_amount' => (int) $delivered->cod_amount]);

            // En livraison
            $out = $warehouse($products['AM-SAC-RAPHIA'], 1, 'Yopougon', 1);
            $this->prepare($workflow, $admin, $out);
            $dispatcher->assign($admin, $out->fresh(), AssignmentType::Delivery, $koffi);
            $workflow->transition($admin, $out->fresh(), OrderStatus::OutForDelivery);

            // Client injoignable : colis remis en stock à l'entrepôt
            $back = $warehouse($products['AM-ENSEMBLE'], 1, 'Port-Bouët', 2);
            $this->prepare($workflow, $admin, $back);
            $dispatcher->assign($admin, $back->fresh(), AssignmentType::Delivery, $koffi);
            $workflow->transition($admin, $back->fresh(), OrderStatus::OutForDelivery);
            $reasons = IncidentReason::availableTo($baobab->id)->where('applies_to', '!=', 'pickup')->where('requires_date', false);
            $reason = (clone $reasons)->where('code', 'unreachable')->first() ?? $reasons->first();
            $workflow->transition($admin, $back->fresh(), OrderStatus::DeliveryFailed, ['incident_reason_id' => $reason?->id, 'note' => 'Client injoignable']);
            $this->releaseCourier($back);
            $workflow->transition($admin, $back->fresh(), OrderStatus::Returned, ['note' => 'Client injoignable : remis sur l\'étagère']);

            // À préparer
            $warehouse($products['AM-BOUCLES'], 2, 'Plateau', 3);
        }

        $extra = max(0, min(10, (int) $this->option('commandes')));
        $catalog = array_values($products);
        for ($n = 0; $n < $extra; $n++) {
            $order = $warehouse($catalog[$n % count($catalog)], 1, self::DESTINATIONS[$n % count(self::DESTINATIONS)], $n + 4);
            $this->line("Commande {$order->tracking_code} d'Aminata Mode à préparer à l'entrepôt");
        }

        Directory::forget();

        $this->info('Décor de la vidéo du stockage prêt : '.collect($companies)->map(fn ($c) => $c['company']->name)->implode(', ').'.');
        // Adresse complète de chaque compte : de quoi se connecter sans chercher
        $this->table(['Compte', 'Adresse', 'Identifiant', 'Mot de passe'], [
            ...collect($companies)->values()->map(fn ($c, $i) => ["Administrateur {$c['company']->name}", $c['company']->url('/admin'), '07110001'.($i + 1).'0', self::PASSWORD]),
            ['Agent de dépôt Baobab Express', $baobab->url('/admin'), '0711000141', self::PASSWORD],
            ['Livreur Koffi Yao', $baobab->url('/livreur'), '0711000142', self::PASSWORD],
            ['Livreuse Awa Koné', $baobab->url('/livreur'), '0711000143', self::PASSWORD],
            ['E-commerçante Aminata Mode', $baobab->url('/'), '0511000101', self::PASSWORD],
        ]);

        return self::SUCCESS;
    }

    private function company(string $slug, string $name, string $phone, string $pitch): ?Company
    {
        $company = Company::where('slug', $slug)->first();
        if ($company !== null && ! str_ends_with((string) $company->email, self::EMAIL_DOMAIN)) {
            $this->error("L'adresse « {$slug} » appartient déjà à une autre entreprise : rien n'est modifié.");

            return null;
        }

        $company ??= Company::create(['slug' => $slug, 'name' => $name, 'phone' => $phone,
            'email' => 'contact-'.$slug.self::EMAIL_DOMAIN, 'timezone' => 'Africa/Abidjan']);
        app(CompanyProvisioner::class)->provision($company);

        $company->forceFill([
            'status' => 'active',
            'trial_ends_at' => $company->trial_ends_at ?? now()->addDays(60),
            'directory_listed' => true,
            'directory_pitch' => $pitch,
            // Jibiat Marchand : l'e-commerçant crée son compte et se connecte en un clic
            'merchant_signup' => true,
            'merchant_signup_verify' => false,
            // Commandes de Jibiat Marchand validées sans l'équipe ; numéros fictifs : personne n'est prévenu
            'validation_mode' => Company::VALIDATION_AUTO,
            'notify_recipients' => false,
            'require_delivery_code' => false,
            'ask_recipient_rating' => false,
        ])->save();
        $this->logo($company);

        return $company;
    }

    /**
     * Logo de démonstration (resources/demo/logos), posé comme le ferait l'administrateur, avec la couleur de
     * l'espace e-commerçant tirée du logo. Un logo déjà déposé n'est jamais remplacé.
     */
    private function logo(Company $company): void
    {
        $source = resource_path("demo/logos/{$company->slug}.png");
        if ($company->logo_path !== null || ! is_file($source)) {
            return;
        }

        $path = "branding/company-{$company->id}/logo-demo.png";
        Storage::disk('local')->put($path, (string) file_get_contents($source));
        $company->forceFill(['logo_path' => $path])->save();
        Appearance::applyLogoPalette($company, LogoColors::for($company)['palettes'][0] ?? null);
    }

    /**
     * Grille : prix de départ dans la même commune, 500 F de plus entre communes.
     *
     * @param  Collection<string, int>  $zones
     */
    private function pricing(Company $company, Collection $zones, int $base): void
    {
        $grid = PricingGrid::withoutGlobalScopes()->where('company_id', $company->id)->where('is_default', true)->first();
        $ids = $zones->only(self::DESTINATIONS)->values();
        foreach ($ids as $origin) {
            foreach ($ids as $destination) {
                if ($origin > $destination) {
                    continue;
                }
                PricingRule::updateOrCreate(
                    ['pricing_grid_id' => $grid->id, 'origin_zone_id' => $origin, 'destination_zone_id' => $destination],
                    ['price' => $origin === $destination ? $base : $base + 500, 'is_symmetric' => true],
                );
            }
        }
    }

    /**
     * E-commerçants dont l'historique fait les chiffres de l'annuaire.
     *
     * @param  Collection<string, int>  $zones
     * @return Collection<int, Merchant>
     */
    private function historyMerchants(Company $company, Collection $zones, int $i): Collection
    {
        return collect([
            ['Boutique Chic', 'Mariam Koné', 'Cocody'],
            ['Saveurs d\'Ivoire', 'Fatou Diallo', 'Yopougon'],
            ['Tech Store', 'Jean Kouadio', 'Marcory'],
        ])->map(function (array $m, int $n) use ($company, $zones, $i) {
            $phone = '05110002'.$i.$n;
            $merchant = $this->merchant($company, $zones, $m[0], $m[1], $phone, $m[2], 'Adresse de démonstration');
            $this->user($company, Role::MerchantOwner, $m[1], $phone, $merchant);

            return $merchant;
        });
    }

    /**
     * Courses des 85 derniers jours, arrivées au bout (livrées ou revenues), pour les chiffres de l'annuaire.
     * Créées une seule fois : relancer la commande ne les double pas.
     *
     * @param  Collection<int, Merchant>  $merchants
     * @param  Collection<string, int>  $zones
     */
    private function history(OrderService $orders, Company $company, Collection $merchants, Collection $zones, int $count, float $success): void
    {
        $done = Order::forCompany($company->id)->whereIn('merchant_id', $merchants->pluck('id'))->count();
        $owners = User::whereIn('merchant_id', $merchants->pluck('id'))->get()->keyBy('merchant_id');

        for ($n = $done; $n < $count; $n++) {
            $merchant = $merchants[$n % $merchants->count()];
            $order = $orders->create($owners[$merchant->id], $merchant, [
                'recipient_name' => self::RECIPIENTS[$n % count(self::RECIPIENTS)],
                'recipient_phone' => $this->fakePhone(),
                'delivery_zone_id' => $zones[self::DESTINATIONS[$n % count(self::DESTINATIONS)]],
                'delivery_address' => 'Adresse de démonstration',
                'items_amount' => 5000 * (1 + $n % 5),
                'description' => 'Colis',
            ], 'api');

            $createdAt = now()->subDays(mt_rand(1, 85))->setTime(mt_rand(8, 12), mt_rand(0, 59));
            $ok = $n % 100 < (int) round($success * 100);
            $order->forceFill([
                'status' => $ok ? OrderStatus::Delivered : OrderStatus::Returned,
                'created_at' => $createdAt,
                'confirmed_at' => $createdAt,
                'delivered_at' => $ok ? $createdAt->copy()->addMinutes(mt_rand(180, 600)) : null,
            ])->saveQuietly();
        }
    }

    /**
     * @param  Collection<string, int>  $zones
     */
    private function merchant(Company $company, Collection $zones, string $business, string $contact, string $phone, string $zone, string $address): Merchant
    {
        $merchant = Merchant::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'phone' => '+225'.$phone],
            ['business_name' => $business, 'contact_name' => $contact, 'whatsapp_phone' => $phone,
                'pickup_zone_id' => $zones[$zone], 'pickup_address' => $address, 'status' => 'active'],
        );
        $merchant->forceFill(['default_fee_payer' => FeePayer::Recipient])->save();

        return $merchant;
    }

    /**
     * @param  Collection<string, int>  $zones
     * @param  list<string>  $zoneNames
     */
    private function courier(Company $company, string $name, string $phone, Collection $zones, array $zoneNames): Courier
    {
        $user = $this->user($company, Role::Courier, $name, $phone);
        $courier = Courier::withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $courier->forceFill(['vehicle_type' => 'moto', 'max_parcels' => 15, 'max_cash' => 300000, 'is_available' => true])->save();
        $courier->zones()->sync(collect($zoneNames)->mapWithKeys(fn ($z) => [$zones[$z] => ['is_backup' => false]])->all());

        return $courier;
    }

    /**
     * Produits d'Aminata Mode reçus une fois à l'entrepôt.
     *
     * @return array<string, Product> par référence
     */
    private function stock(StockKeeper $stock, User $admin, Merchant $merchant, Hub $hub): array
    {
        $location = $stock->location($merchant, $hub);

        return collect(self::PRODUCTS)->mapWithKeys(function (array $p) use ($stock, $admin, $merchant, $location) {
            [$sku, $name, $price, $quantity] = $p;
            $product = Product::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $merchant->company_id, 'merchant_id' => $merchant->id, 'sku' => $sku],
                ['name' => $name, 'price' => $price, 'low_stock_threshold' => 3, 'is_active' => true],
            );
            if ($product->wasRecentlyCreated) {
                $stock->receive($admin, $product, $location, $quantity, 'Dépôt du stock par Aminata Mode');
            }

            return [$sku => $product];
        })->all();
    }

    /** Commande d'entrepôt validée puis préparée au dépôt */
    private function prepare(OrderWorkflow $workflow, User $admin, Order $order): void
    {
        if ($order->fresh()->status === OrderStatus::Pending) {
            $workflow->transition($admin, $order->fresh(), OrderStatus::Confirmed);
        }
        $workflow->transition($admin, $order->fresh(), OrderStatus::AtHub);
    }

    /** Le livreur a rapporté le colis à l'entrepôt */
    private function releaseCourier(Order $order): void
    {
        $order->fresh()->forceFill(['held_by_courier_id' => null])->save();
    }

    private function fakePhone(): string
    {
        // Plage fictive +225 07 99 00 xx xx
        return '079900'.str_pad((string) ($this->phoneSeq++ % 10000), 4, '0', STR_PAD_LEFT);
    }

    private function user(Company $company, Role $role, string $name, string $phone, ?Merchant $merchant = null): User
    {
        $user = User::forCompany($company->id)->where('phone', '+225'.$phone)->first() ?? User::create([
            'company_id' => $company->id,
            'merchant_id' => $merchant?->id,
            'name' => $name,
            'phone' => $phone,
            'password' => self::PASSWORD,
        ]);
        $user->syncRoles([$role->value]);
        $user->syncCourierProfile();

        return $user;
    }
}

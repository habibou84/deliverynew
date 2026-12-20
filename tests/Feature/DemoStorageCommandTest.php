<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StorageContract;
use App\Services\Connect\Directory;
use Database\Seeders\IncidentReasonsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Décor de la vidéo du stockage : trois entreprises dans l'annuaire avec leurs chiffres, l'entrepôt de Baobab
 * Express avec le stock et les commandes d'Aminata Mode ; jamais en production.
 */
class DemoStorageCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sets_up_the_directory_and_the_warehouse(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, IncidentReasonsSeeder::class]);
        Storage::fake('local');

        $this->artisan('demo:stockage')->assertSuccessful();
        // Relancée : rien en double, deux commandes de plus à préparer
        $this->artisan('demo:stockage', ['--commandes' => 2])->assertSuccessful();

        $baobab = Company::where('slug', 'baobab-express')->firstOrFail();
        $this->assertTrue($baobab->directory_listed);
        $this->assertTrue((bool) $baobab->merchant_signup);
        // Logo de démonstration posé, servi à l'annuaire
        $this->assertSame("branding/company-{$baobab->id}/logo-demo.png", $baobab->logo_path);
        Storage::disk('local')->assertExists($baobab->logo_path);

        // Annuaire : Baobab Express d'abord, chiffres affichés (plus de 20 courses arrivées au bout)
        Directory::forget();
        $entries = collect(app(Directory::class)->all())->whereIn('slug', ['baobab-express', 'lagune-colis', 'sika-livraison'])->values();
        $this->assertSame(['baobab-express', 'lagune-colis', 'sika-livraison'], $entries->pluck('slug')->all());
        $this->assertSame(1000, $entries[0]['price_from']);
        $this->assertNotNull($entries[0]['stats']['success_rate']);
        $this->assertGreaterThan(0.9, $entries[0]['stats']['success_rate']);
        $this->assertNotNull($entries[0]['stats']['average_delivery_hours']);
        $this->assertNotNull($entries[0]['logo_url']);

        // Aminata Mode : contrat par commande préparée, commandes d'entrepôt dans chaque état
        $aminata = $baobab->merchants()->where('business_name', 'Aminata Mode')->firstOrFail();
        $contract = StorageContract::withoutGlobalScopes()->where('merchant_id', $aminata->id)->sole();
        $this->assertSame('300 F par commande préparée', $contract->describe());

        $orders = Order::forCompany($baobab->id)->where('merchant_id', $aminata->id)->get();
        $this->assertTrue($orders->every(fn (Order $o) => $o->fromWarehouse()));
        $this->assertSame(
            ['confirmed' => 3, 'delivered' => 1, 'out_for_delivery' => 1, 'returned' => 1],
            $orders->countBy(fn (Order $o) => $o->status->value)->sortKeys()->all(),
        );

        // Ensemble remis en stock : de nouveau sur l'étagère ; robe livrée : sortie du stock
        $level = fn (string $sku) => StockLevel::where('product_id', Product::withoutGlobalScopes()->where('sku', $sku)->value('id'))->sole();
        $this->assertSame(12, $level('AM-ENSEMBLE')->on_hand);
        $this->assertSame(19, $level('AM-ROBE-WAX')->on_hand);
        $this->assertSame(OrderStatus::Returned, $orders->firstWhere('description', '1 × Ensemble pagne deux pièces')->status);
    }

    public function test_it_never_takes_over_a_real_company_nor_runs_in_production(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Company::create(['slug' => 'baobab-express', 'name' => 'Vraie entreprise', 'email' => 'contact@exemple.ci']);

        $this->artisan('demo:stockage')->assertFailed();
        $this->assertSame('Vraie entreprise', Company::where('slug', 'baobab-express')->value('name'));

        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('demo:stockage')->assertFailed();
        $this->assertNull(Company::where('slug', 'lagune-colis')->first());
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Relais entre livreurs (relays) : plus une fonction de base, un module du Pro. Les formules payantes le gardent
 * (ajouté à leurs modules, sauf si la console l'avait retiré) ; une formule gratuite (0 F, hors « À la livraison ») ne
 * l'a plus. À la course livrée, il suit le Pro comme les autres modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('plans')->get(['id', 'features', 'features_off', 'price_monthly', 'pricing']) as $plan) {
            $features = json_decode($plan->features ?? '[]', true) ?: [];
            $off = json_decode($plan->features_off ?? '[]', true) ?: [];
            $free = ($plan->pricing ?? 'flat') !== 'percent' && (int) $plan->price_monthly === 0;
            if (! $free && ! in_array('relays', $features, true) && ! in_array('relays', $off, true)) {
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode([...$features, 'relays'])]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $features = array_values(array_diff(json_decode($plan->features ?? '[]', true) ?: [], ['relays']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }
    }
};

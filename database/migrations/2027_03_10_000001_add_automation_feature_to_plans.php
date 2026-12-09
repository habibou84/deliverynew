<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * L'assignation automatique devient un module (« automation »), compris dans le Pro à la course livrée. Les formules
 * d'abonnement existantes le gardent toutes : rien ne change pour leurs entreprises ; la console peut le retirer
 * formule par formule.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $features = json_decode($plan->features ?? '[]', true) ?: [];
            if (! in_array('automation', $features, true)) {
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode([...$features, 'automation'])]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $features = array_values(array_diff(json_decode($plan->features ?? '[]', true) ?: [], ['automation']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }
    }
};

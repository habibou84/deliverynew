<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nouveau module « Disponibilité en direct » (live_availability), réservé aux formules Pro : les formules d'abonnement
 * qui comprennent déjà tous les autres modules (Pro, Entreprise) le reçoivent ; les autres (Essentiel) non. La console
 * peut changer ce choix formule par formule. À la course livrée, il suit le Pro comme les autres modules.
 */
return new class extends Migration
{
    private const MODULES = [
        'whatsapp_bot', 'api', 'stock', 'shop', 'advanced_stats', 'custom_domain', 'automation', 'client_confirmation',
        'call_proof', 'door_payment', 'courier_watch',
    ];

    public function up(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $features = json_decode($plan->features ?? '[]', true) ?: [];
            if (array_diff(self::MODULES, $features) === [] && ! in_array('live_availability', $features, true)) {
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode([...$features, 'live_availability'])]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $features = array_values(array_diff(json_decode($plan->features ?? '[]', true) ?: [], ['live_availability']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }
    }
};

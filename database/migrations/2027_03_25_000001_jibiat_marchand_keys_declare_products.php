<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Contrat 1.20 : les clés déjà données à Jibiat Marchand (qui lisent le stock) reçoivent la portée « stock:write »,
 * pour que le marchand y déclare les produits qu'il dépose à l'entrepôt sans reconnecter son entreprise.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('api_keys')->where('client', 'jibiat-marchand')->get(['id', 'scopes']) as $key) {
            $scopes = json_decode($key->scopes ?? '[]', true) ?: [];
            if (in_array('stock:read', $scopes, true) && ! in_array('stock:write', $scopes, true)) {
                DB::table('api_keys')->where('id', $key->id)->update(['scopes' => json_encode([...$scopes, 'stock:write'])]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('api_keys')->where('client', 'jibiat-marchand')->get(['id', 'scopes']) as $key) {
            $scopes = json_decode($key->scopes ?? '[]', true) ?: [];
            DB::table('api_keys')->where('id', $key->id)->update(['scopes' => json_encode(array_values(array_diff($scopes, ['stock:write'])))]);
        }
    }
};

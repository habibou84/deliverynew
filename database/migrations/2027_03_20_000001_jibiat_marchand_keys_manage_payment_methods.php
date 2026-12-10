<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Contrat 1.16 : les clés déjà données à Jibiat Marchand (qui lisent les reversements) reçoivent la portée
 * « payouts:write », pour que le marchand y gère ses moyens de paiement sans reconnecter son entreprise.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('api_keys')->where('client', 'jibiat-marchand')->get(['id', 'scopes']) as $key) {
            $scopes = json_decode($key->scopes ?? '[]', true) ?: [];
            if (in_array('payouts:read', $scopes, true) && ! in_array('payouts:write', $scopes, true)) {
                DB::table('api_keys')->where('id', $key->id)->update(['scopes' => json_encode([...$scopes, 'payouts:write'])]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('api_keys')->where('client', 'jibiat-marchand')->get(['id', 'scopes']) as $key) {
            $scopes = json_decode($key->scopes ?? '[]', true) ?: [];
            DB::table('api_keys')->where('id', $key->id)->update(['scopes' => json_encode(array_values(array_diff($scopes, ['payouts:write'])))]);
        }
    }
};

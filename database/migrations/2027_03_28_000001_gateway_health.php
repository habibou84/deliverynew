<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Téléphone des paiements (application Passerelle) : son dernier signe de vie (batterie, branchement, accès aux
 * notifications) et les problèmes déjà signalés à l'agence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->json('wave_gateway_health')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('wave_gateway_health'));
    }
};

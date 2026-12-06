<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relais entre livreurs : on peut les couper (activés par défaut). Coupés, le livreur qui livre part sans relais
 * et le colis passe chez lui au départ ; plus d'écran Relais ni de colis « à relayer ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('relays_enabled')->default(true)->after('relay_required');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('relays_enabled'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offre gratuite et Pro (facturation à la course livrée) : l'administrateur a-t-il vu le message qui la présente ?
 * (sinon il s'affiche à sa première connexion après le passage à cette offre)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('pro_intro_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('pro_intro_seen_at'));
    }
};

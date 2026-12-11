<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connexion directe d'une boutique inscrite avec le lien d'invitation de l'entreprise (contrat 1.25) : ouverte
 * sans validation ni confirmation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connect_requests', function (Blueprint $table) {
            $table->boolean('invited')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('connect_requests', function (Blueprint $table) {
            $table->dropColumn('invited');
        });
    }
};

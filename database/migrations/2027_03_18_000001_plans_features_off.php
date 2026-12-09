<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fonctionnalités qu'une formule retire alors que leur règle les donnerait : détail d'un module (chemin
        // retour, Orange Money à la porte…) ou fonctionnalité de base (relais, import…). Vide : rien ne change.
        Schema::table('plans', function (Blueprint $table) {
            $table->json('features_off')->nullable()->after('features');
        });
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('features_off'));
    }
};

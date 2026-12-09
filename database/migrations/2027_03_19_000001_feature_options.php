<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fonctionnalités qu'une formule propose en option payante : { clé: prix par mois }
        Schema::table('plans', function (Blueprint $table) {
            $table->json('feature_options')->nullable()->after('features_off');
        });
        // Une demande d'option porte une plateforme (android, ios) ou la clé d'une fonctionnalité du catalogue
        Schema::table('app_options', function (Blueprint $table) {
            $table->string('platform', 40)->change();
        });
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('feature_options'));
    }
};

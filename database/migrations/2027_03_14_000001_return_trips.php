<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chemin retour : en fin de tournée, le livreur récupère près de là où il termine les colis qu'il peut livrer le
 * jour même en rentrant. Communes retour du livreur (dans l'ordre du trajet) et réglages de l'entreprise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('couriers', function (Blueprint $table) {
            // Communes traversées pour rentrer, dans l'ordre du trajet (identifiants de zones)
            $table->json('return_zone_ids')->nullable();
        });

        Schema::table('companies', function (Blueprint $table) {
            // off, trial (essai : rien n'est envoyé, le choix est noté), on
            $table->string('return_trips', 10)->default('off');
            // Le retour commence quand il reste au livreur ce nombre de livraisons de départ, ou moins
            $table->unsignedTinyInteger('return_trips_remaining')->default(2);
            // Colis sur le chemin retour qu'il faut au moins pour envoyer le livreur les récupérer
            $table->unsignedTinyInteger('return_trips_min_parcels')->default(2);
            // Colis retour au maximum par livreur et par jour (null : sans limite)
            $table->unsignedTinyInteger('return_trips_max_parcels')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['return_trips', 'return_trips_remaining', 'return_trips_min_parcels', 'return_trips_max_parcels']));
        Schema::table('couriers', fn (Blueprint $table) => $table->dropColumn('return_zone_ids'));
    }
};

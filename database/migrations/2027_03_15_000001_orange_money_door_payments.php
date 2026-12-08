<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement à la porte par Orange Money : le client envoie le montant au numéro Orange Money de l'agence ; le SMS
 * « Transfert de … recu de … » lu par le téléphone de l'agence confirme le paiement, comme pour Wave.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Numéro Orange Money qui reçoit les paiements des clients (vide : pas proposé)
            $table->string('orange_door_number', 20)->nullable();
            // Frais ajoutés au montant demandé au client, en pourcentage (retrait à la charge du client)
            $table->decimal('orange_door_fee_percent', 4, 2)->default(0);
        });

        Schema::table('door_payments', function (Blueprint $table) {
            $table->string('method', 20)->default('wave');
            // Frais demandés en plus du montant de la course
            $table->unsignedInteger('fee')->default(0);
            // Référence du paiement chez l'opérateur (« PP261207.1223.A55291 »)
            $table->string('provider_ref', 60)->nullable();
        });

        Schema::table('door_wave_notifications', function (Blueprint $table) {
            $table->string('method', 20)->default('wave');
            $table->string('provider_ref', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('door_wave_notifications', fn (Blueprint $table) => $table->dropColumn(['method', 'provider_ref']));
        Schema::table('door_payments', fn (Blueprint $table) => $table->dropColumn(['method', 'fee', 'provider_ref']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['orange_door_number', 'orange_door_fee_percent']));
    }
};

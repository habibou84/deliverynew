<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facturation « à la course livrée », à côté de l'abonnement (au choix, par entreprise) :
 * - tout le travail manuel est gratuit, sans limite ; le Pro (modules, automatisation, IA) se paie d'avance en packs
 *   de courses, une course retirée du solde à chaque livraison réussie ;
 * - le solde peut finir la journée sous zéro (jamais coupé en pleine tournée), repris sur la recharge suivante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // subscription (abonnement : formule, essai, factures de période) ou delivery (à la course livrée)
            $table->string('billing_mode', 20)->default('subscription');
            // Jour du dernier changement de mode : l'abonnement ne facture jamais les jours passés dans l'autre mode
            $table->date('billing_mode_since')->nullable();
            // Solde de courses Pro (peut passer sous zéro) et jour où il s'est épuisé (le Pro tient jusqu'au soir)
            $table->integer('pro_credits')->default(0);
            $table->date('pro_exhausted_on')->nullable();
            // Interrupteur du Pro, tenu par l'entreprise
            $table->boolean('pro_enabled')->default(true);
            // Courses offertes au départ : une seule fois
            $table->timestamp('pro_welcomed_at')->nullable();
            // Alerte « solde bas » déjà envoyée pour ce solde
            $table->timestamp('pro_low_alerted_at')->nullable();
            // Actions de l'IA comprises dans les packs (solde sans échéance)
            $table->integer('ai_credits')->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            // Course comptée dans le solde Pro à sa livraison (une seule fois, même corrigée puis livrée de nouveau)
            $table->timestamp('pro_billed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('pro_billed_at');
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['billing_mode', 'billing_mode_since', 'pro_credits', 'pro_exhausted_on', 'pro_enabled', 'pro_welcomed_at', 'pro_low_alerted_at', 'ai_credits']);
        });
    }
};

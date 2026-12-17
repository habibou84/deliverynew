<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formule par défaut (attribuée aux nouvelles entreprises, et reprise quand une formule payante n'est pas payée) et
 * livreurs réduits au nombre permis par cette formule : gardés au choix de l'entreprise, suspendus par la formule
 * (réactivés au retour d'une formule payante), suspension en attente tant que le livreur a des colis ou de l'argent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('is_active');
        });
        Schema::table('couriers', function (Blueprint $table) {
            $table->boolean('kept_on_free')->default(false);
            $table->timestamp('plan_suspended_at')->nullable();
            $table->timestamp('plan_suspension_due_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('couriers', function (Blueprint $table) {
            $table->dropColumn(['kept_on_free', 'plan_suspended_at', 'plan_suspension_due_at']);
        });
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('is_default');
        });
    }
};

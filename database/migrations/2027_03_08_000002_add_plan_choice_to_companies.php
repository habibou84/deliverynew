<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Sans formule » n'est plus « illimité » : une entreprise sans formule est soit en illimité (comme avant), soit
 * invitée à choisir elle-même sa formule (must_choose_plan). plan_started_at : jour où elle l'a choisie, début de
 * sa facturation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('must_choose_plan')->default(false);
            $table->date('plan_started_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['must_choose_plan', 'plan_started_at']);
        });
    }
};

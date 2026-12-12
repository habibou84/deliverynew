<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement à la porte que le livreur déclare payé alors que rien ne s'affiche : l'agence est alertée, relancée, et
 * décide à la main (reçu ou non reçu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('door_payments', function (Blueprint $table) {
            $table->timestamp('claimed_at')->nullable();
            $table->json('alerts')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('door_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['claimed_at', 'alerts', 'decided_at']);
        });
    }
};

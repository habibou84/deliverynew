<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Confirmation du client le matin : un WhatsApp annonce la livraison du jour et demande comment il paiera
 * (mobile money ou espèces). Sa réponse est notée sur la course et montrée au livreur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('payment_ask')->default(false);
            $table->string('payment_ask_time', 5)->default('08:00');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_choice', 20)->nullable();
            $table->timestamp('payment_choice_asked_at')->nullable();
            $table->timestamp('payment_choice_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['payment_ask', 'payment_ask_time']));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['payment_choice', 'payment_choice_asked_at', 'payment_choice_at']));
    }
};

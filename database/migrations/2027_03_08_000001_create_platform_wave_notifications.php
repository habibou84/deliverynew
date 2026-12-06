<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications « Paiement réussi » de Wave Business, transmises par le téléphone du compte marchand (application
 * Passerelle Wave) : elles valident seules le paiement annoncé du même numéro et du même montant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_wave_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64)->unique(); // la même notification renvoyée par le téléphone ne compte qu'une fois
            $table->string('text', 500);
            $table->string('payer_name', 120)->nullable();
            $table->string('payer_phone', 30)->nullable();
            $table->unsignedInteger('amount')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->string('outcome', 20)->index(); // matched | unmatched | ambiguous | ignored
            $table->foreignId('platform_wave_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_wave_notifications');
    }
};

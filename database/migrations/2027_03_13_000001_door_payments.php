<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement Wave à la porte : le livreur montre le QR code du compte Wave de l'agence ; le téléphone de l'agence
 * (application Passerelle Wave) transmet la notification de Wave Business, qui confirme le paiement tout seul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('wave_door_link', 500)->nullable();
            $table->string('wave_gateway_token', 64)->nullable()->index();
            $table->timestamp('wave_gateway_seen_at')->nullable();
        });

        Schema::create('door_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('status', 20)->default('pending');
            $table->string('payer_name')->nullable();
            $table->string('payer_phone', 20)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'amount']);
            $table->index('order_id');
        });

        Schema::create('door_wave_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('fingerprint', 64);
            $table->string('text', 500);
            $table->string('payer_name')->nullable();
            $table->string('payer_phone', 20)->nullable();
            $table->unsignedInteger('amount')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('outcome', 20);
            $table->foreignId('door_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('door_wave_notifications');
        Schema::dropIfExists('door_payments');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['wave_door_link', 'wave_gateway_token', 'wave_gateway_seen_at']));
    }
};

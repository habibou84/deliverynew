<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Arrivages (contrat 1.27) : dépôt de stock annoncé par le marchand, puis compté par l'entreprise à la réception.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_arrivals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hub_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('announced');
            $table->date('expected_date');
            $table->string('method', 20)->default('drop_off');
            $table->string('note', 500)->nullable();
            $table->string('difference_note', 500)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('late_notified_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'expected_date']);
            $table->index(['merchant_id', 'id']);
        });

        Schema::create('stock_arrival_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_arrival_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('announced');
            $table->unsignedInteger('received')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_arrival_lines');
        Schema::dropIfExists('stock_arrivals');
    }
};

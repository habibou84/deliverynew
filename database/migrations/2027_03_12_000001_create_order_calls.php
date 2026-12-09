<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preuve d'appel : les appels du livreur au client (ou à l'e-commerçant) d'une course. « verified » : lu dans le
 * journal d'appels du téléphone par l'application Android (heure et durée réelles) ; sinon, simple appui sur
 * « Appeler » dans l'application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('party', 20);
            $table->timestamp('started_at');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->boolean('verified')->default(false);
            $table->timestamps();
            $table->index(['order_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_calls');
    }
};

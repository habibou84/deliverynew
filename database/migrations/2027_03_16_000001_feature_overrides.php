<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Exceptions de la console : une fonctionnalité offerte ou coupée pour une entreprise, avec motif et date de
        // fin facultative. Une ligne terminée (ended_at) reste pour l'historique.
        Schema::create('feature_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 40);
            $table->string('state', 3);
            $table->date('until')->nullable();
            $table->string('reason', 300);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'feature', 'ended_at']);
            $table->index(['ended_at', 'until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_overrides');
    }
};

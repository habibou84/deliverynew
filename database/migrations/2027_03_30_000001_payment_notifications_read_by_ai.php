<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notification de Wave ou SMS d'Orange Money lu par l'IA (les règles ne reconnaissaient plus la phrase) : jamais
 * validé seul, montré comme tel au validateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['platform_wave_notifications', 'door_wave_notifications'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('read_by_ai')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['platform_wave_notifications', 'door_wave_notifications'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('read_by_ai');
            });
        }
    }
};

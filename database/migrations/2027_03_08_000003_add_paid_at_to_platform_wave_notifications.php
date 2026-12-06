<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date et heure du paiement écrites par Wave dans sa notification (« le 06/12/2026 08h45 ») : plus sûres que
 * l'heure d'arrivée sur le téléphone, qui peut être en retard (téléphone éteint ou sans réseau).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_wave_notifications', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('platform_wave_notifications', function (Blueprint $table) {
            $table->dropColumn('paid_at');
        });
    }
};

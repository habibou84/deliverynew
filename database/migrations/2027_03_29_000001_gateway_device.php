<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Téléphone des paiements (application Passerelle) : la clé publique du téléphone relié (ses envois sont signés, le
 * code de liaison seul ne suffit plus) et le code choisi sur le téléphone pour répondre « Reçu » ou « Non reçu ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->text('wave_gateway_key')->nullable();
            $table->string('wave_gateway_pin')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['wave_gateway_key', 'wave_gateway_pin']));
    }
};

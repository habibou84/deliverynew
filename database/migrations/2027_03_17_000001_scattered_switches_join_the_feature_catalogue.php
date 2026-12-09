<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Les interrupteurs dispersés de la console rejoignent le catalogue des fonctionnalités, valeurs reprises telles
     * quelles : WhatsApp par QR code autorisé → fonctionnalité offerte ; Jibiat IA coupée → fonctionnalité coupée ;
     * reprise de l'ancienne application fermée → interrupteur général éteint. Les anciennes colonnes restent en place.
     */
    public function up(): void
    {
        $now = now();
        $row = fn (int $company, string $feature, string $state) => [
            'company_id' => $company, 'feature' => $feature, 'state' => $state,
            'reason' => 'Repris du réglage précédent de la console', 'created_at' => $now, 'updated_at' => $now,
        ];
        $rows = [
            ...DB::table('companies')->where('whatsapp_qr_enabled', true)->pluck('id')->map(fn ($id) => $row((int) $id, 'whatsapp_qr', 'on'))->all(),
            ...DB::table('companies')->where('ai_disabled', true)->pluck('id')->map(fn ($id) => $row((int) $id, 'jibiat_ai', 'off'))->all(),
        ];
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('feature_overrides')->insert($chunk);
        }

        if (DB::table('platform_settings')->where('key', 'legacy_enabled')->value('value') === '0') {
            $switches = (array) json_decode((string) DB::table('platform_settings')->where('key', 'features.switches')->value('value'), true);
            $switches['legacy'] = false;
            DB::table('platform_settings')->updateOrInsert(['key' => 'features.switches'], ['value' => json_encode($switches), 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('feature_overrides')->where('reason', 'Repris du réglage précédent de la console')->delete();
    }
};

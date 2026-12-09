<?php

namespace App\Console\Commands;

use App\Models\WhatsAppAccount;
use App\Services\Messaging\WhatsAppConnection;
use Illuminate\Console\Command;

class VerifyPlatformWhatsApp extends Command
{
    protected $signature = 'whatsapp:verify';

    protected $description = 'Vérifie auprès de Meta le numéro officiel de Jibiat : un numéro supprimé ou un accès retiré chez Meta passe en erreur dans la console';

    public function handle(WhatsAppConnection $connection): int
    {
        $account = WhatsAppAccount::platform();
        if ($account === null || ! $account->isConfigured() || ! in_array($account->status, ['connected', 'error'], true)) {
            $this->info('Aucune connexion officielle à vérifier.');

            return self::SUCCESS;
        }

        // Meta injoignable : l'état reste tel quel, nouvel essai au prochain passage
        $connection->connect($account, keepOnOutage: true);
        $this->info($account->status === 'connected' ? 'Connexion officielle vérifiée.' : 'Connexion officielle en erreur : '.$account->last_error);

        return self::SUCCESS;
    }
}

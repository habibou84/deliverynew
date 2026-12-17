<?php

namespace App\Console\Commands;

use App\Services\Platform\Billing;
use App\Services\Platform\PlanCouriers;
use Illuminate\Console\Command;

class DowngradeUnpaidPlans extends Command
{
    protected $signature = 'billing:downgrade {--pending : seulement les suspensions de livreurs en attente}';

    protected $description = 'Formule payante impayée après le délai de grâce : retour à la formule par défaut ; livreurs au-delà de sa limite suspendus dès qu\'ils sont libres';

    public function handle(Billing $billing, PlanCouriers $couriers): int
    {
        if (! $this->option('pending')) {
            $this->info($billing->downgradeUnpaid().' entreprise(s) repassée(s) à la formule par défaut.');
        }
        $this->info($couriers->settlePending().' livreur(s) suspendu(s) une fois libres.');

        return self::SUCCESS;
    }
}

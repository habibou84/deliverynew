<?php

namespace App\Console\Commands;

use App\Services\Couriers\LiveAvailability;
use Illuminate\Console\Command;

class NotifyLiveAvailability extends Command
{
    protected $signature = 'availability:notify';

    protected $description = 'Prévient les e-commerçants abonnés (webhook availability.changed) quand la disponibilité des livreurs près de leur lieu de ramassage change';

    public function handle(LiveAvailability $live): int
    {
        $this->info($live->notifyChanges().' webhook(s) envoyé(s).');

        return self::SUCCESS;
    }
}

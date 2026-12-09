<?php

namespace App\Console\Commands;

use App\Services\Platform\Features;
use Illuminate\Console\Command;

class ExpireFeatureOverrides extends Command
{
    protected $signature = 'features:expire';

    protected $description = 'Termine les fonctionnalités offertes ou coupées dont la date est passée, et prévient avant la fin d\'une offre';

    public function handle(Features $features): int
    {
        $done = $features->expire();
        $this->info("{$done['ended']} exception(s) terminée(s), {$done['reminded']} rappel(s).");

        return self::SUCCESS;
    }
}

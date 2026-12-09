<?php

namespace App\Console\Commands;

use App\Services\Orders\PaymentChoices;
use Illuminate\Console\Command;

class AskPaymentChoice extends Command
{
    protected $signature = 'orders:payment-choice';

    protected $description = 'Confirmation du client : annonce la livraison du jour sur WhatsApp et demande comment il paiera';

    public function handle(PaymentChoices $choices): int
    {
        $this->info("Clients prévenus : {$choices->tick()}");

        return self::SUCCESS;
    }
}

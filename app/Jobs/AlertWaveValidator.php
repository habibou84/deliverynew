<?php

namespace App\Jobs;

use App\Services\Platform\WavePayments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Paiement Wave d'une facture, déclaré payé par l'entreprise : si la notification de Wave Business ne l'a pas validé
 * seule au bout du délai, le validateur est prévenu pour décider à la main.
 */
class AlertWaveValidator implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $paymentId) {}

    public function handle(WavePayments $payments): void
    {
        $payments->alertIfStillPending($this->paymentId);
    }
}

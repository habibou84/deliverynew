<?php

namespace App\Jobs;

use App\Services\Payments\DoorPayments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Paiement à la porte déclaré payé par le livreur : si la notification de Wave Business ou le SMS d'Orange Money ne
 * l'a pas confirmé seul au bout du délai, l'agence est prévenue pour vérifier et décider.
 */
class AlertDoorPayment implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $paymentId) {}

    public function handle(DoorPayments $payments): void
    {
        $payments->alertIfStillPending($this->paymentId);
    }
}

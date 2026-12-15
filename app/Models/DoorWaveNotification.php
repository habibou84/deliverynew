<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Notification de Wave Business reçue du téléphone d'une agence (paiement à la porte), et ce qu'elle a donné :
 * matched (a confirmé un paiement demandé), unmatched, ambiguous (plusieurs courses possibles) ou ignored.
 */
class DoorWaveNotification extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'fingerprint', 'text', 'payer_name', 'payer_phone', 'amount', 'paid_at', 'outcome', 'door_payment_id', 'method', 'provider_ref', 'read_by_ai'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime', 'read_by_ai' => 'boolean'];
    }
}

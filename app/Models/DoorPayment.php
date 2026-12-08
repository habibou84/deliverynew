<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement Wave demandé à la porte par un livreur, confirmé par la notification de Wave Business de l'agence.
 */
class DoorPayment extends Model
{
    use BelongsToCompany;

    public const PENDING = 'pending';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['company_id', 'order_id', 'user_id', 'amount', 'status', 'payer_name', 'payer_phone', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Référence portée par l'encaissement de la course quand ce paiement l'a réglée */
    public function reference(): string
    {
        return 'WAVE-'.$this->id;
    }
}

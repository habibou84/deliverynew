<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement demandé à la porte par un livreur, par Wave ou Orange Money, confirmé par la notification de Wave Business
 * ou le SMS d'Orange Money reçu sur le téléphone de l'agence.
 */
class DoorPayment extends Model
{
    use BelongsToCompany;

    public const PENDING = 'pending';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    /** L'agence a vérifié : rien reçu */
    public const MISSING = 'missing';

    public const WAVE = 'wave';

    public const ORANGE_MONEY = 'orange_money';

    protected $fillable = ['company_id', 'order_id', 'user_id', 'amount', 'status', 'payer_name', 'payer_phone', 'paid_at', 'method', 'fee', 'provider_ref', 'claimed_at', 'alerts', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'fee' => 'integer', 'paid_at' => 'datetime', 'claimed_at' => 'datetime', 'alerts' => 'array', 'decided_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Référence portée par l'encaissement de la course quand ce paiement l'a réglée */
    public function reference(): string
    {
        return ($this->method === self::ORANGE_MONEY ? 'OM-' : 'WAVE-').$this->id;
    }
}

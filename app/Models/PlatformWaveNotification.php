<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Notification de Wave Business reçue du téléphone du compte marchand, et ce qu'elle a donné.
 */
class PlatformWaveNotification extends Model
{
    /** A validé un paiement annoncé */
    public const MATCHED = 'matched';

    /** Paiement reçu, mais aucun paiement annoncé de ce numéro et de ce montant */
    public const UNMATCHED = 'unmatched';

    /** Plusieurs factures possibles : au validateur de choisir */
    public const AMBIGUOUS = 'ambiguous';

    /** Pas un paiement reçu, ou texte non compris */
    public const IGNORED = 'ignored';

    protected $fillable = ['fingerprint', 'text', 'payer_name', 'payer_phone', 'amount', 'posted_at', 'paid_at', 'outcome', 'platform_wave_payment_id', 'read_by_ai'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'posted_at' => 'datetime', 'paid_at' => 'datetime', 'read_by_ai' => 'boolean'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PlatformWavePayment::class, 'platform_wave_payment_id');
    }
}

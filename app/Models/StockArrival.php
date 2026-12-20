<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Arrivage (contrat 1.27) : dépôt annoncé par le marchand à un entrepôt, puis compté à la réception.
 */
class StockArrival extends Model
{
    use BelongsToCompany;

    public const ANNOUNCED = 'announced';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['company_id', 'merchant_id', 'hub_id', 'status', 'expected_date', 'method', 'note', 'difference_note', 'received_at', 'received_by', 'cancelled_at', 'late_notified_at'];

    protected function casts(): array
    {
        return [
            'expected_date' => 'date',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'late_notified_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function hub(): BelongsTo
    {
        return $this->belongsTo(Hub::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockArrivalLine::class);
    }

    public function reference(): string
    {
        return 'ARR-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** Jour annoncé passé, pas encore reçu */
    public function isLate(): bool
    {
        return $this->status === self::ANNOUNCED && $this->expected_date->lt(today());
    }
}

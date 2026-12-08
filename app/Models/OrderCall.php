<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Appel d'un livreur au client ou à l'e-commerçant d'une course (preuve d'appel).
 */
class OrderCall extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'order_id', 'user_id', 'phone', 'party', 'started_at', 'duration_seconds', 'verified'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'duration_seconds' => 'integer', 'verified' => 'boolean'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockArrivalLine extends Model
{
    protected $fillable = ['stock_arrival_id', 'product_id', 'announced', 'received'];

    protected function casts(): array
    {
        return ['announced' => 'integer', 'received' => 'integer'];
    }

    public function arrival(): BelongsTo
    {
        return $this->belongsTo(StockArrival::class, 'stock_arrival_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}

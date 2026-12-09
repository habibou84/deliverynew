<?php

namespace App\Models;

use App\Services\Platform\Features;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Exception de la console pour une entreprise : fonctionnalité offerte (on) ou coupée (off), avec un motif et une
 * date de fin facultative (dernier jour compris). Terminée : la ligne reste pour l'historique.
 */
class FeatureOverride extends Model
{
    public const ON = 'on';

    public const OFF = 'off';

    protected $fillable = ['company_id', 'feature', 'state', 'until', 'reason', 'created_by', 'ended_at', 'ended_by', 'reminded_at'];

    protected function casts(): array
    {
        return [
            'until' => 'immutable_date',
            'ended_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // Le calcul des droits garde les exceptions en mémoire le temps d'une requête
        static::saved(fn () => app(Features::class)->forget());
        static::deleted(fn () => app(Features::class)->forget());
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

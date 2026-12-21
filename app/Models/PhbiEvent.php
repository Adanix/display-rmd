<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhbiEvent extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'name',
        'slug',
        'event_date',
        'hijri_reference',
        'source',
        'override_reason',
        'countdown_enabled',
        'status',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'countdown_enabled' => 'boolean',
        ];
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }
}

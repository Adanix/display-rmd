<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RamadanSeason extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'hijri_year',
        'starts_on',
        'ends_on',
        'eid_fitri_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'hijri_year' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'eid_fitri_date' => 'date',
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

    public function activities(): HasMany
    {
        return $this->hasMany(RamadanActivity::class);
    }
}

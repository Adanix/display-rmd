<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FundAccount extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'code',
        'name',
        'category',
        'target_amount',
        'is_active',
        'show_on_tv',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'is_active' => 'boolean',
            'show_on_tv' => 'boolean',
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

    public function entries(): HasMany
    {
        return $this->hasMany(FinanceEntry::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(FinanceReport::class);
    }
}

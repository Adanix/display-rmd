<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarDay extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'gregorian_date',
        'hijri_date',
        'hijri_day',
        'hijri_month_name',
        'hijri_year',
        'hijri_month',
        'source',
        'source_payload',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'gregorian_date' => 'date',
            'hijri_day' => 'integer',
            'hijri_year' => 'integer',
            'hijri_month' => 'integer',
            'source_payload' => 'array',
            'verified_at' => 'datetime',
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

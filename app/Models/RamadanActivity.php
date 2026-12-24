<?php

namespace App\Models;

use App\Enums\RamadanActivityType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RamadanActivity extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'ramadan_season_id',
        'activity_type',
        'ramadan_day',
        'title',
        'speaker_name',
        'mc_name',
        'topic',
        'date',
        'starts_at',
        'ends_at',
        'venue',
        'notes',
        'status',
        'poster_media_id',
    ];

    protected function casts(): array
    {
        return [
            'activity_type' => RamadanActivityType::class,
            'ramadan_day' => 'integer',
            'date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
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

    public function season(): BelongsTo
    {
        return $this->belongsTo(RamadanSeason::class, 'ramadan_season_id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'poster_media_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FridaySchedule extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'friday_date',
        'imam_name',
        'khatib_name',
        'muadzin_name',
        'bilal_name',
        'khutbah_theme',
        'notes',
        'khutbah_starts_at',
        'prayer_starts_at',
        'status',
        'poster_media_id',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'friday_date' => 'date',
            'khutbah_starts_at' => 'datetime',
            'prayer_starts_at' => 'datetime',
            'published_at' => 'datetime',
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

    public function poster(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'poster_media_id');
    }
}

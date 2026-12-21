<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrayerSchedule extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'local_date',
        'timezone',
        'source',
        'source_version',
        'source_reference',
        'imsak_time',
        'subuh_time',
        'syuruq_time',
        'dhuha_time',
        'dzuhur_time',
        'ashar_time',
        'maghrib_time',
        'isya_time',
        'subuh_at_utc',
        'dzuhur_at_utc',
        'ashar_at_utc',
        'maghrib_at_utc',
        'isya_at_utc',
        'derived_fields',
        'verification_status',
        'raw_payload',
        'checksum',
        'fetched_at',
        'verified_at',
        'verified_by',
        'is_manual_override',
        'is_current',
        'override_reason',
        'overridden_by',
    ];

    protected function casts(): array
    {
        return [
            'local_date' => 'date',
            'source_version' => 'integer',
            'subuh_at_utc' => 'datetime',
            'dzuhur_at_utc' => 'datetime',
            'ashar_at_utc' => 'datetime',
            'maghrib_at_utc' => 'datetime',
            'isya_at_utc' => 'datetime',
            'derived_fields' => 'array',
            'raw_payload' => 'array',
            'fetched_at' => 'datetime',
            'verified_at' => 'datetime',
            'is_manual_override' => 'boolean',
            'is_current' => 'boolean',
        ];
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function scopeCurrentVerified(Builder $query): Builder
    {
        return $query->where('is_current', true)->where('verification_status', 'verified');
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    /**
     * @return array<string, string|null>
     */
    public function orderedTimesArray(): array
    {
        return [
            'imsak' => $this->imsak_time,
            'subuh' => $this->subuh_time,
            'syuruq' => $this->syuruq_time,
            'dhuha' => $this->dhuha_time,
            'dzuhur' => $this->dzuhur_time,
            'ashar' => $this->ashar_time,
            'maghrib' => $this->maghrib_time,
            'isya' => $this->isya_time,
        ];
    }
}

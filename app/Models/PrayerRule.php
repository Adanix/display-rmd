<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrayerRule extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'source',
        'location_name',
        'latitude',
        'longitude',
        'timezone',
        'calculation_method',
        'hijri_rollover_policy',
        'correction_minutes',
        'pre_adhan_minutes',
        'adhan_fallback_minutes',
        'iqamah_minutes',
        'dim_minutes',
        'imsak_offset_minutes',
        'dhuha_offset_minutes',
        'derive_imsak_fallback',
        'derive_dhuha_fallback',
        'enabled_audio',
        'friday_suppression_start',
        'friday_suppression_end',
        'show_dim_clock',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'correction_minutes' => 'array',
            'pre_adhan_minutes' => 'array',
            'adhan_fallback_minutes' => 'integer',
            'iqamah_minutes' => 'array',
            'dim_minutes' => 'array',
            'imsak_offset_minutes' => 'integer',
            'dhuha_offset_minutes' => 'integer',
            'derive_imsak_fallback' => 'boolean',
            'derive_dhuha_fallback' => 'boolean',
            'enabled_audio' => 'array',
            'show_dim_clock' => 'boolean',
        ];
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public static function defaultAttributes(): array
    {
        return [
            'source' => 'khgt',
            'location_name' => config('masjid.khgt.default_location_name'),
            'latitude' => config('masjid.khgt.default_latitude'),
            'longitude' => config('masjid.khgt.default_longitude'),
            'timezone' => config('masjid.default_timezone', 'Asia/Jakarta'),
            'calculation_method' => 'khgt_muhammadiyah',
            'hijri_rollover_policy' => 'civil_midnight',
            'correction_minutes' => [
                'imsak' => 0,
                'subuh' => 0,
                'syuruq' => 0,
                'dhuha' => 0,
                'dzuhur' => 0,
                'ashar' => 0,
                'maghrib' => 0,
                'isya' => 0,
            ],
            'pre_adhan_minutes' => config('masjid.prayer.default_pre_adhan_minutes'),
            'adhan_fallback_minutes' => config('masjid.prayer.default_adhan_fallback_minutes', 4),
            'iqamah_minutes' => config('masjid.prayer.default_iqamah_minutes'),
            'dim_minutes' => config('masjid.prayer.default_dim_minutes'),
            'imsak_offset_minutes' => config('masjid.prayer.default_imsak_offset_minutes', 10),
            'dhuha_offset_minutes' => config('masjid.prayer.default_dhuha_offset_minutes', 20),
            'derive_imsak_fallback' => true,
            'derive_dhuha_fallback' => true,
            'enabled_audio' => [
                'tarhim_enabled' => false,
                'adhan_enabled' => true,
                'fallback_beep' => false,
            ],
            'friday_suppression_start' => '11:00',
            'friday_suppression_end' => '13:30',
            'show_dim_clock' => false,
        ];
    }
}

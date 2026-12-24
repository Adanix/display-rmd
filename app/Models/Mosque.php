<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Mosque extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'slug',
        'short_address',
        'full_address',
        'contact_phone',
        'show_contact_on_tv',
        'logo_media_id',
        'timezone',
        'default_language',
        'display_language',
        'latitude',
        'longitude',
        'calendar_policy',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'show_contact_on_tv' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'logo_media_id');
    }

    public function prayerRule(): HasOne
    {
        return $this->hasOne(PrayerRule::class);
    }

    public function displaySetting(): HasOne
    {
        return $this->hasOne(DisplaySetting::class);
    }

    public function tvDevices(): HasMany
    {
        return $this->hasMany(TvDevice::class);
    }

    public function prayerSchedules(): HasMany
    {
        return $this->hasMany(PrayerSchedule::class);
    }

    public function kultumSchedules(): HasMany
    {
        return $this->hasMany(KultumSchedule::class);
    }

    public function serambiBookings(): HasMany
    {
        return $this->hasMany(SerambiBooking::class);
    }

    public function ramadanSeasons(): HasMany
    {
        return $this->hasMany(RamadanSeason::class);
    }

    public function fundAccounts(): HasMany
    {
        return $this->hasMany(FundAccount::class);
    }

    public function displaySnapshots(): HasMany
    {
        return $this->hasMany(DisplaySnapshot::class);
    }

    public function currentSnapshot(): HasOne
    {
        return $this->hasOne(DisplaySnapshot::class)->where('is_current', true);
    }
}

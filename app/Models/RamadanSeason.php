<?php

namespace App\Models;

use Carbon\CarbonImmutable;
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
        'duration_days',
        'calendar_source',
        'khgt_synced_at',
        'khgt_metadata',
        'pre_ramadan_display_days',
        'force_show_now',
        'tarawih_use_prayer_schedule',
        'tarawih_after_isya_minutes',
        'tarawih_switch_time',
        'kuliah_subuh_switch_time',
        'buka_bersama_switch_time',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'hijri_year' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'eid_fitri_date' => 'date',
            'duration_days' => 'integer',
            'khgt_synced_at' => 'datetime',
            'khgt_metadata' => 'array',
            'pre_ramadan_display_days' => 'integer',
            'force_show_now' => 'boolean',
            'tarawih_use_prayer_schedule' => 'boolean',
            'tarawih_after_isya_minutes' => 'integer',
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

    public function effectiveDurationDays(): int
    {
        if ($this->duration_days >= 28 && $this->duration_days <= 30) {
            return (int) $this->duration_days;
        }

        if ($this->starts_on !== null && $this->ends_on !== null) {
            $computed = ((int) $this->starts_on->diffInDays($this->ends_on, false)) + 1;

            return max(1, min(30, $computed));
        }

        return 30;
    }

    public function isVisibleOnTvAt(CarbonImmutable $localToday): bool
    {
        if ($this->status !== 'published' || $this->starts_on === null || $this->ends_on === null) {
            return false;
        }

        $tz = $localToday->getTimezone()->getName();
        $localDay = $localToday->startOfDay();
        $endDay = CarbonImmutable::parse($this->ends_on->format('Y-m-d'), $tz)->startOfDay();

        if ($localDay->gt($endDay)) {
            return false;
        }

        if ($this->force_show_now) {
            return true;
        }

        $leadDays = max(0, min(60, (int) ($this->pre_ramadan_display_days ?? 7)));
        $displayStart = CarbonImmutable::parse($this->starts_on->format('Y-m-d'), $tz)
            ->startOfDay()
            ->subDays($leadDays);

        return $localDay->gte($displayStart);
    }

    /**
     * Build the exact ordered schedule slots (1..duration_days) aligned with KHGT dates.
     *
     * @return list<array{
     *     ramadan_day: int,
     *     gregorian_date: string,
     *     tarawih_date: string,
     *     is_friday: bool,
     *     pasaran: ?string
     * }>
     */
    public function ramadanDaysList(): array
    {
        if ($this->starts_on === null) {
            return [];
        }

        $days = [];
        $count = $this->effectiveDurationDays();
        $start = CarbonImmutable::parse($this->starts_on->format('Y-m-d'));
        $khgtDays = is_array($this->khgt_metadata['days'] ?? null) ? $this->khgt_metadata['days'] : [];
        $khgtByDay = [];

        foreach ($khgtDays as $row) {
            if (is_array($row) && isset($row['ramadan_day'], $row['gregorian_date'])) {
                $khgtByDay[(int) $row['ramadan_day']] = $row;
            }
        }

        for ($i = 1; $i <= $count; $i++) {
            $fromMeta = $khgtByDay[$i] ?? null;
            $gregorian = is_array($fromMeta)
                ? CarbonImmutable::parse((string) $fromMeta['gregorian_date'])
                : $start->addDays($i - 1);

            $days[] = [
                'ramadan_day' => $i,
                'gregorian_date' => $gregorian->format('Y-m-d'),
                'tarawih_date' => $gregorian->subDay()->format('Y-m-d'),
                'is_friday' => $gregorian->dayOfWeekIso === 5,
                'pasaran' => is_array($fromMeta) && is_string($fromMeta['pasaran'] ?? null) ? $fromMeta['pasaran'] : null,
            ];
        }

        return $days;
    }

    /**
     * All Fridays falling inside this Ramadan season.
     *
     * @return list<array{
     *     friday_index: int,
     *     ramadan_day: int,
     *     gregorian_date: string,
     *     pasaran: ?string
     * }>
     */
    public function ramadanFridaysList(): array
    {
        $fridays = [];
        $idx = 1;

        foreach ($this->ramadanDaysList() as $day) {
            if (! $day['is_friday']) {
                continue;
            }

            $fridays[] = [
                'friday_index' => $idx,
                'ramadan_day' => $day['ramadan_day'],
                'gregorian_date' => $day['gregorian_date'],
                'pasaran' => $day['pasaran'],
            ];
            $idx++;
        }

        return $fridays;
    }
}

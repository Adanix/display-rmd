<?php

namespace App\Services\Prayer;

use App\Models\CalendarDay;
use App\Models\Mosque;
use App\Models\PrayerSchedule;
use Carbon\CarbonInterface;

class CalendarService
{
    private const MONTH_NUMBER_MAP = [
        'muharram' => 1,
        'safar' => 2,
        'rabiul awal' => 3,
        'rabiul awwal' => 3,
        'rabiul akhir' => 4,
        'jumadil awal' => 5,
        'jumadil ula' => 5,
        'jumadil akhir' => 6,
        'jumadil akhirah' => 6,
        'rajab' => 7,
        'syaban' => 8,
        'sya\'ban' => 8,
        'ramadhan' => 9,
        'ramadan' => 9,
        'syawal' => 10,
        'syawwal' => 10,
        'dzulqadah' => 11,
        'dzulkaidah' => 11,
        'zulkaidah' => 11,
        'dzulhijjah' => 12,
        'zulhijjah' => 12,
    ];

    public function __construct(private readonly KhgtApiClient $khgtClient) {}

    public function syncTodayFromKhgt(Mosque $mosque): ?CalendarDay
    {
        $payload = $this->khgtClient->fetchTodayCalendar($mosque);

        return $this->persistTodayPayload($mosque, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function persistTodayPayload(Mosque $mosque, array $payload): ?CalendarDay
    {
        $data = $payload['data'] ?? null;

        if (! is_array($data) || ! is_string($data['query_date'] ?? null)) {
            return null;
        }

        $hijriInfo = is_array($data['hijri_date'] ?? null) ? $data['hijri_date'] : [];
        $monthName = is_string($hijriInfo['month'] ?? null) ? $hijriInfo['month'] : null;
        $monthNumber = $monthName !== null
            ? (self::MONTH_NUMBER_MAP[strtolower(trim($monthName))] ?? 1)
            : 1;

        $formatted = is_string($data['hijri_formatted'] ?? null)
            ? $data['hijri_formatted']
            : trim(($hijriInfo['day'] ?? '').' '.($monthName ?? '').' '.($hijriInfo['year'] ?? '').' H');

        return CalendarDay::query()->updateOrCreate(
            [
                'mosque_id' => $mosque->id,
                'gregorian_date' => $data['query_date'],
                'source' => 'khgt',
            ],
            [
                'hijri_date' => $formatted,
                'hijri_day' => is_numeric($hijriInfo['day'] ?? null) ? (int) $hijriInfo['day'] : null,
                'hijri_month_name' => $monthName,
                'hijri_year' => is_numeric($hijriInfo['year'] ?? null) ? (int) $hijriInfo['year'] : 1448,
                'hijri_month' => $monthNumber,
                'source_payload' => $payload,
                'verified_at' => now()->utc(),
            ]
        );
    }

    /**
     * @return array{timezone: string, gregorian_date: string, hijri_date: ?string, calendar_source: string, verified_at: ?string}
     */
    public function resolveForDisplay(Mosque $mosque, CarbonInterface $nowUtc, ?PrayerSchedule $todaySchedule = null): array
    {
        $timezone = $mosque->prayerRule?->timezone ?: $mosque->timezone;
        $localNow = $nowUtc->copy()->setTimezone($timezone);
        $targetDate = $localNow->format('Y-m-d');

        $rolloverPolicy = $mosque->prayerRule?->hijri_rollover_policy ?? 'civil_midnight';
        if (
            $rolloverPolicy === 'after_maghrib'
            && $todaySchedule?->maghrib_at_utc !== null
            && $nowUtc->gte($todaySchedule->maghrib_at_utc)
        ) {
            $targetDate = $localNow->addDay()->format('Y-m-d');
        }

        $day = CalendarDay::query()
            ->forMosque($mosque->id)
            ->whereDate('gregorian_date', $targetDate)
            ->where('source', $mosque->calendar_policy)
            ->first();

        if ($day === null) {
            $day = CalendarDay::query()
                ->forMosque($mosque->id)
                ->whereDate('gregorian_date', '<=', $targetDate)
                ->orderByDesc('gregorian_date')
                ->first();
        }

        return [
            'timezone' => $timezone,
            'gregorian_date' => $localNow->format('Y-m-d'),
            'hijri_date' => $day?->hijri_date,
            'calendar_source' => $mosque->calendar_policy,
            'verified_at' => $day?->verified_at?->utc()->toIso8601String(),
        ];
    }
}

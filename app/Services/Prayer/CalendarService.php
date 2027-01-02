<?php

namespace App\Services\Prayer;

use App\Models\CalendarDay;
use App\Models\Mosque;
use App\Models\PrayerSchedule;
use App\Support\MosqueTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;
use IntlDateFormatter;
use Throwable;

class CalendarService
{
    private const MONTH_NUMBER_MAP = [
        'muharam' => 1,
        'muharram' => 1,
        'safar' => 2,
        'shafar' => 2,
        'rabiul awal' => 3,
        'rabiul awwal' => 3,
        'rabi al-awwal' => 3,
        'rabiul akhir' => 4,
        'rabiul tsani' => 4,
        'rabi al-thani' => 4,
        'jumadil awal' => 5,
        'jumadil awwal' => 5,
        'jumadil ula' => 5,
        'jumadil akhir' => 6,
        'jumadil akhirah' => 6,
        'jumadil tsani' => 6,
        'jumadil tsaniyah' => 6,
        'rajab' => 7,
        'syaban' => 8,
        'syakban' => 8,
        'shaban' => 8,
        'ramadhan' => 9,
        'ramadan' => 9,
        'ramadlan' => 9,
        'syawal' => 10,
        'syawwal' => 10,
        'shawwal' => 10,
        'dzulqadah' => 11,
        'dzulqodah' => 11,
        'dzulkaidah' => 11,
        'zulkaidah' => 11,
        'zulqadah' => 11,
        'zulqodah' => 11,
        'dhu al-qidah' => 11,
        'dhu al-qadah' => 11,
        'dzulhijjah' => 12,
        'dzulhijah' => 12,
        'zulhijjah' => 12,
        'zulhijah' => 12,
        'dhu al-hijjah' => 12,
    ];

    /** @var array<int, string> */
    private const MONTH_NAME_BY_NUMBER = [
        1 => 'Muharam',
        2 => 'Safar',
        3 => 'Rabiul Awal',
        4 => 'Rabiul Akhir',
        5 => 'Jumadil Awal',
        6 => 'Jumadil Akhir',
        7 => 'Rajab',
        8 => 'Syaban',
        9 => 'Ramadhan',
        10 => 'Syawal',
        11 => 'Zulkaidah',
        12 => 'Zulhijah',
    ];

    public function __construct(private readonly KhgtApiClient $khgtClient) {}

    /**
     * Sync full official KHGT Hijri calendar for the current local year (plus previous year in Jan-Feb
     * and next year in Nov-Dec so Hijri months spanning Gregorian year boundaries are always covered),
     * falling back to `/api/calendar/today` only if the annual endpoint did not provide today's row.
     */
    public function syncTodayFromKhgt(Mosque $mosque): ?CalendarDay
    {
        $timezone = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $localNow = CarbonImmutable::now($timezone);
        $todayDate = $localNow->format('Y-m-d');
        $currentYear = (int) $localNow->format('Y');
        $currentMonth = (int) $localNow->format('n');

        $yearsToSync = match (true) {
            $currentMonth <= 2 => [$currentYear - 1, $currentYear],
            $currentMonth >= 11 => [$currentYear, $currentYear + 1],
            default => [$currentYear],
        };

        foreach ($yearsToSync as $year) {
            try {
                $this->syncAnnualFromKhgt($mosque, $year);
            } catch (Throwable) {
                // Fall through to today endpoint below if annual fetch fails
            }
        }

        $todayExact = $this->findOfficialCalendarDay($mosque, $todayDate);
        if ($todayExact !== null) {
            return $todayExact;
        }

        $payload = $this->khgtClient->fetchTodayCalendar($mosque);

        return $this->persistTodayPayload($mosque, $payload);
    }

    public function hasOfficialCoverage(Mosque $mosque, string $todayDate, string $tomorrowDate): bool
    {
        return $this->findOfficialCalendarDay($mosque, $todayDate) !== null
            && $this->findOfficialCalendarDay($mosque, $tomorrowDate) !== null;
    }

    public function findOfficialCalendarDay(Mosque $mosque, string $date): ?CalendarDay
    {
        $exact = $this->findExactCalendarDay($mosque, $date);

        return ($exact !== null && ! $this->isDummyFixture($exact)) ? $exact : null;
    }

    public function syncAnnualFromKhgt(Mosque $mosque, int $year): int
    {
        $payload = $this->khgtClient->fetchAnnualCalendar($mosque, $year);

        return $this->persistAnnualPayload($mosque, $payload);
    }

    /**
     * Persist every Gregorian -> Hijri date mapping from KHGT `/api/calendar/{year}` response.
     *
     * @param  array<string, mixed>  $payload
     */
    public function persistAnnualPayload(Mosque $mosque, array $payload): int
    {
        $months = $payload['data'] ?? null;
        if (! is_array($months) || $months === []) {
            return 0;
        }

        $nowStr = now()->utc()->format('Y-m-d H:i:s');
        $byDate = [];

        foreach ($months as $month) {
            if (! is_array($month)) {
                continue;
            }

            $monthName = trim((string) ($month['hijri_month_name'] ?? $month['hijri_month'] ?? ''));
            $hijriYear = isset($month['hijri_year']) ? (int) $month['hijri_year'] : 0;
            $rawDays = $month['days'] ?? null;

            if ($monthName === '' || $hijriYear < 1300 || ! is_array($rawDays)) {
                continue;
            }

            $monthNumber = $this->resolveMonthNumber($monthName);
            if ($monthNumber === null) {
                continue;
            }
            $calendarMode = is_string($month['calendar_mode'] ?? null) ? $month['calendar_mode'] : 'khgt_default';
            $apiSource = is_string($month['source'] ?? null) ? $month['source'] : 'official_database';

            foreach ($rawDays as $cell) {
                if (! is_array($cell)) {
                    continue;
                }

                $hDay = isset($cell['hijri_date']) ? (int) $cell['hijri_date'] : 0;
                $gDay = isset($cell['gregorian_date']) ? (int) $cell['gregorian_date'] : 0;
                $gMonthZero = isset($cell['gregorian_month']) ? (int) $cell['gregorian_month'] : -1;
                $gYear = isset($cell['gregorian_year']) ? (int) $cell['gregorian_year'] : 0;

                if ($hDay < 1 || $hDay > 30 || $gDay < 1 || $gDay > 31 || $gMonthZero < 0 || $gMonthZero > 11 || $gYear < 1900 || ! checkdate($gMonthZero + 1, $gDay, $gYear)) {
                    continue;
                }

                $gregorianDate = CarbonImmutable::create($gYear, $gMonthZero + 1, $gDay)->format('Y-m-d');

                $byDate[$gregorianDate] = [
                    'id' => (string) Str::ulid(),
                    'mosque_id' => $mosque->id,
                    'gregorian_date' => $gregorianDate,
                    'hijri_date' => "{$hDay} {$monthName} {$hijriYear} H",
                    'hijri_day' => $hDay,
                    'hijri_month_name' => $monthName,
                    'hijri_year' => $hijriYear,
                    'hijri_month' => $monthNumber,
                    'source' => 'khgt',
                    'source_payload' => json_encode([
                        'source' => $apiSource,
                        'calendar_mode' => $calendarMode,
                        'pasaran' => is_string($cell['pasaran'] ?? null) ? trim($cell['pasaran']) : null,
                    ], JSON_UNESCAPED_UNICODE),
                    'verified_at' => $nowStr,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ];
            }
        }

        if ($byDate === []) {
            return 0;
        }

        $rows = array_values($byDate);
        foreach (array_chunk($rows, 200) as $chunk) {
            CalendarDay::query()->upsert(
                $chunk,
                ['mosque_id', 'gregorian_date', 'source'],
                ['hijri_date', 'hijri_day', 'hijri_month_name', 'hijri_year', 'hijri_month', 'source_payload', 'verified_at', 'updated_at'],
            );
        }

        return count($rows);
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
        $monthNumber = $monthName !== null ? ($this->resolveMonthNumber($monthName) ?? 1) : 1;
        $hijriYear = is_numeric($hijriInfo['year'] ?? null)
            ? (int) $hijriInfo['year']
            : (int) round(((int) substr($data['query_date'], 0, 4) - 621.5643) / 0.970224);

        $formatted = is_string($data['hijri_formatted'] ?? null)
            ? $data['hijri_formatted']
            : trim(($hijriInfo['day'] ?? '').' '.($monthName ?? '').' '.$hijriYear.' H');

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
                'hijri_year' => $hijriYear,
                'hijri_month' => $monthNumber,
                'source_payload' => $payload,
                'verified_at' => now()->utc(),
            ]
        );
    }

    /**
     * Resolve Gregorian (resets at 00:00 local/WIB) and Hijriah (rolls over after Maghrib by default).
     *
     * @return array{
     *     timezone: string,
     *     gregorian_date: string,
     *     hijri_date: ?string,
     *     hijri_date_before_maghrib: ?string,
     *     hijri_date_after_maghrib: ?string,
     *     hijri_rollover_policy: string,
     *     maghrib_at_utc: ?string,
     *     calendar_source: string,
     *     verified_at: ?string
     * }
     */
    public function resolveForDisplay(Mosque $mosque, CarbonInterface $nowUtc, ?PrayerSchedule $todaySchedule = null): array
    {
        $timezone = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $localNow = CarbonImmutable::instance($nowUtc)->setTimezone($timezone);
        $todayDate = $localNow->format('Y-m-d');
        $tomorrowDate = $localNow->addDay()->format('Y-m-d');

        $todayDay = $this->findCalendarDay($mosque, $todayDate);
        $tomorrowDay = $this->findExactCalendarDay($mosque, $tomorrowDate);

        $rawBefore = $this->resolveHijriStringForDate($mosque, $todayDate, $todayDay);
        $usedFallback = false;
        $fallbackSource = null;

        if ($rawBefore === null) {
            $fallbackToday = $this->calculateFallbackHijri($todayDate);
            $rawBefore = $fallbackToday['formatted'];
            $usedFallback = true;
            $fallbackSource = $fallbackToday['source'];
        }

        $beforeMaghribHijri = $this->sanitizeHijriDisplay($rawBefore);

        if ($usedFallback) {
            $rawAfter = ($tomorrowDay !== null && ! $this->isDummyFixture($tomorrowDay))
                ? (string) $tomorrowDay->hijri_date
                : $this->calculateFallbackHijri($tomorrowDate)['formatted'];
        } else {
            $rawAfter = $this->resolveNextHijriDate($mosque, $todayDate, $todayDay, $tomorrowDay, $beforeMaghribHijri)
                ?? $this->calculateFallbackHijri($tomorrowDate)['formatted'];
        }

        $afterMaghribHijri = $this->sanitizeHijriDisplay($rawAfter);

        $rolloverPolicy = $mosque->prayerRule?->hijri_rollover_policy ?? 'after_maghrib';
        $maghribAtUtc = $this->resolveMaghribAtUtc($mosque, $todayDate, $timezone, $todaySchedule);
        $isPastMaghrib = $nowUtc->gte($maghribAtUtc);

        $activeHijri = ($rolloverPolicy === 'after_maghrib' && $isPastMaghrib)
            ? ($afterMaghribHijri ?? $beforeMaghribHijri)
            : $beforeMaghribHijri;

        return [
            'timezone' => $timezone,
            'gregorian_date' => $todayDate,
            'hijri_date' => $activeHijri,
            'hijri_date_before_maghrib' => $beforeMaghribHijri,
            'hijri_date_after_maghrib' => $afterMaghribHijri ?? $beforeMaghribHijri,
            'hijri_rollover_policy' => $rolloverPolicy,
            'maghrib_at_utc' => $maghribAtUtc->toIso8601String(),
            'calendar_source' => $usedFallback ? ($fallbackSource ?? 'fallback_tabular') : $mosque->calendar_policy,
            'verified_at' => $usedFallback ? null : $todayDay?->verified_at?->utc()->toIso8601String(),
        ];
    }

    private function findExactCalendarDay(Mosque $mosque, string $date): ?CalendarDay
    {
        $day = CalendarDay::query()
            ->forMosque($mosque->id)
            ->whereDate('gregorian_date', $date)
            ->where('source', $mosque->calendar_policy)
            ->first();

        if ($day !== null) {
            return $day;
        }

        return CalendarDay::query()
            ->forMosque($mosque->id)
            ->whereDate('gregorian_date', $date)
            ->first();
    }

    private function findCalendarDay(Mosque $mosque, string $date): ?CalendarDay
    {
        $exact = $this->findExactCalendarDay($mosque, $date);

        if ($exact !== null && ! $this->isDummyFixture($exact)) {
            return $exact;
        }

        // Prefer a recent official non-dummy row over stale dummy fixture rows
        $recentOfficial = CalendarDay::query()
            ->forMosque($mosque->id)
            ->whereDate('gregorian_date', '<=', $date)
            ->orderByDesc('gregorian_date')
            ->limit(15)
            ->get()
            ->first(fn (CalendarDay $candidate): bool => ! $this->isDummyFixture($candidate));

        if ($recentOfficial !== null) {
            return $recentOfficial;
        }

        if ($exact !== null) {
            return $exact;
        }

        return CalendarDay::query()
            ->forMosque($mosque->id)
            ->whereDate('gregorian_date', '<=', $date)
            ->orderByDesc('gregorian_date')
            ->first();
    }

    private function resolveHijriStringForDate(Mosque $mosque, string $targetDate, ?CalendarDay $anchorDay): ?string
    {
        if ($anchorDay === null) {
            return null;
        }

        $anchorDateStr = $anchorDay->gregorian_date->format('Y-m-d');
        if ($anchorDateStr === $targetDate) {
            return (string) $anchorDay->hijri_date;
        }

        $dayDiff = (int) CarbonImmutable::parse($anchorDateStr)->diffInDays(CarbonImmutable::parse($targetDate), false);
        if ($dayDiff < 0 || $dayDiff > 366) {
            return null;
        }

        if ($dayDiff === 0) {
            return (string) $anchorDay->hijri_date;
        }

        return $this->advanceHijriDate($anchorDay, $dayDiff);
    }

    private function resolveNextHijriDate(
        Mosque $mosque,
        string $todayDate,
        ?CalendarDay $todayDay,
        ?CalendarDay $tomorrowDay,
        ?string $todayResolvedHijri,
    ): ?string {
        if ($todayDay === null) {
            return $tomorrowDay?->hijri_date;
        }

        $todayAnchorIsExact = $todayDay->gregorian_date->format('Y-m-d') === $todayDate;

        if ($todayAnchorIsExact && $tomorrowDay !== null && $this->isConsistentNextDay($todayDay, $tomorrowDay)) {
            return $tomorrowDay->hijri_date;
        }

        if ($tomorrowDay !== null && ! $this->isDummyFixture($tomorrowDay)) {
            return $tomorrowDay->hijri_date;
        }

        $anchorDateStr = $todayDay->gregorian_date->format('Y-m-d');
        $tomorrowDateStr = CarbonImmutable::parse($todayDate)->addDay()->format('Y-m-d');
        $dayDiff = (int) CarbonImmutable::parse($anchorDateStr)->diffInDays(CarbonImmutable::parse($tomorrowDateStr), false);

        if ($dayDiff > 0 && $dayDiff <= 367) {
            return $this->advanceHijriDate($todayDay, $dayDiff);
        }

        return $todayResolvedHijri;
    }

    private function isDummyFixture(CalendarDay $day): bool
    {
        return ($day->source_payload['source'] ?? null) === 'dummy_testing_fixture';
    }

    private function isConsistentNextDay(CalendarDay $today, CalendarDay $tomorrow): bool
    {
        if (! $this->isDummyFixture($today) && $this->isDummyFixture($tomorrow)) {
            return false;
        }

        if ($today->hijri_day === null || $tomorrow->hijri_day === null) {
            return true;
        }

        if (
            $tomorrow->hijri_year === $today->hijri_year
            && $tomorrow->hijri_month === $today->hijri_month
            && $tomorrow->hijri_day === $today->hijri_day + 1
        ) {
            return true;
        }

        $expectedNextMonth = $today->hijri_month === 12 ? 1 : $today->hijri_month + 1;
        $expectedNextYear = $today->hijri_month === 12 ? $today->hijri_year + 1 : $today->hijri_year;

        return $today->hijri_day >= 29
            && $tomorrow->hijri_day === 1
            && $tomorrow->hijri_month === $expectedNextMonth
            && $tomorrow->hijri_year === $expectedNextYear;
    }

    private function advanceHijriDate(CalendarDay $anchor, int $daysToAdd): string
    {
        if ($anchor->hijri_day === null || $daysToAdd <= 0) {
            return (string) $anchor->hijri_date;
        }

        $day = (int) $anchor->hijri_day;
        $month = (int) $anchor->hijri_month;
        $year = (int) $anchor->hijri_year;
        $monthName = $anchor->hijri_month_name ?: (self::MONTH_NAME_BY_NUMBER[$month] ?? 'Rajab');

        for ($i = 0; $i < $daysToAdd; $i++) {
            $maxDay = $this->tabularMonthLength($month, $year);
            if ($day < $maxDay) {
                $day++;
            } else {
                $day = 1;
                if ($month >= 12) {
                    $month = 1;
                    $year++;
                } else {
                    $month++;
                }
                $monthName = self::MONTH_NAME_BY_NUMBER[$month] ?? 'Muharam';
            }
        }

        return "{$day} {$monthName} {$year} H";
    }

    private function resolveMaghribAtUtc(
        Mosque $mosque,
        string $todayDate,
        string $timezone,
        ?PrayerSchedule $todaySchedule,
    ): CarbonImmutable {
        if ($todaySchedule?->maghrib_at_utc !== null) {
            return CarbonImmutable::instance($todaySchedule->maghrib_at_utc)->utc();
        }

        if (
            $todaySchedule !== null
            && is_string($todaySchedule->maghrib_time)
            && preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $todaySchedule->maghrib_time) === 1
        ) {
            return MosqueTimezone::localDateTimeToUtc($todayDate, substr($todaySchedule->maghrib_time, 0, 5), $timezone);
        }

        $anchor = CarbonImmutable::parse($todayDate);
        $recentSchedule = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->currentVerified()
            ->whereNotNull('maghrib_time')
            ->whereDate('local_date', '>=', $anchor->subDays(30)->format('Y-m-d'))
            ->whereDate('local_date', '<=', $anchor->addDays(30)->format('Y-m-d'))
            ->orderByDesc('local_date')
            ->first(['maghrib_time']);

        if (
            $recentSchedule !== null
            && is_string($recentSchedule->maghrib_time)
            && preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $recentSchedule->maghrib_time) === 1
        ) {
            return MosqueTimezone::localDateTimeToUtc($todayDate, substr($recentSchedule->maghrib_time, 0, 5), $timezone);
        }

        return MosqueTimezone::localDateTimeToUtc($todayDate, '18:00', $timezone);
    }

    /**
     * Compute a deterministic fallback Hijri date when `calendar_days` has no usable official row.
     *
     * @return array{formatted: string, source: string}
     */
    private function calculateFallbackHijri(string $gregorianDate): array
    {
        if (extension_loaded('intl') && class_exists(IntlDateFormatter::class)) {
            try {
                $formatter = new IntlDateFormatter(
                    'en_US@calendar=islamic-umalqura',
                    IntlDateFormatter::NONE,
                    IntlDateFormatter::NONE,
                    'UTC',
                    IntlDateFormatter::TRADITIONAL,
                    'd-M-y',
                );

                $formatted = $formatter->format(new DateTimeImmutable("{$gregorianDate} 12:00:00", new DateTimeZone('UTC')));
                if (is_string($formatted) && preg_match('/^(\d{1,2})-(\d{1,2})-(\d{3,4})$/', trim($formatted), $m) === 1) {
                    $hDay = (int) $m[1];
                    $hMonth = (int) $m[2];
                    $hYear = (int) $m[3];
                    $monthName = self::MONTH_NAME_BY_NUMBER[$hMonth] ?? null;

                    if ($hDay >= 1 && $hDay <= 30 && $monthName !== null && $hYear >= 1300) {
                        return [
                            'formatted' => "{$hDay} {$monthName} {$hYear} H",
                            'source' => 'fallback_umalqura',
                        ];
                    }
                }
            } catch (Throwable) {
                // Fall through to pure-PHP tabular calculation
            }
        }

        return [
            'formatted' => $this->gregorianToTabularHijri($gregorianDate),
            'source' => 'fallback_tabular',
        ];
    }

    private function gregorianToTabularHijri(string $gregorianDate): string
    {
        [$gYear, $gMonth, $gDay] = array_map('intval', explode('-', $gregorianDate));

        $a = intdiv(14 - $gMonth, 12);
        $y = $gYear + 4800 - $a;
        $m = $gMonth + 12 * $a - 3;
        $jd = $gDay + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;

        $l = $jd - 1948440 + 10632;
        $n = intdiv($l - 1, 10631);
        $l = $l - 10631 * $n + 354;
        $j = (intdiv(10985 - $l, 5316)) * (intdiv(50 * $l, 17719))
            + (intdiv($l, 5670)) * (intdiv(43 * $l, 15238));
        $l = $l - (intdiv(30 - $j, 15)) * (intdiv(17719 * $j, 50))
            - (intdiv($j, 16)) * (intdiv(15238 * $j, 43)) + 29;

        $hMonth = intdiv(24 * $l, 709);
        $hDay = $l - intdiv(709 * $hMonth, 24);
        $hYear = 30 * $n + $j - 30;
        $monthName = self::MONTH_NAME_BY_NUMBER[$hMonth] ?? 'Muharam';

        return "{$hDay} {$monthName} {$hYear} H";
    }

    private function tabularMonthLength(int $month, int $year): int
    {
        if ($month === 12) {
            return $this->isTabularHijriLeapYear($year) ? 30 : 29;
        }

        return ($month % 2 === 1) ? 30 : 29;
    }

    private function isTabularHijriLeapYear(int $year): bool
    {
        return ((11 * $year + 14) % 30) < 11;
    }

    private function resolveMonthNumber(string $monthName): ?int
    {
        $normalized = strtolower(trim($monthName));
        $normalized = str_replace(["'", '’', '`', '‘'], '', $normalized);
        $normalized = (string) (preg_replace('/\s+/', ' ', $normalized) ?? $normalized);

        return self::MONTH_NUMBER_MAP[$normalized] ?? null;
    }

    private function sanitizeHijriDisplay(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $cleaned = preg_replace('/\s*\bKHGT\b\s*/i', ' ', $value) ?? $value;
        $cleaned = trim((string) (preg_replace('/\s{2,}/', ' ', $cleaned) ?? $cleaned));

        return $cleaned !== '' ? $cleaned : null;
    }
}

<?php

namespace App\Services\Prayer;

use App\Enums\RamadanActivityType;
use App\Models\CalendarDay;
use App\Models\Mosque;
use App\Models\RamadanActivity;
use App\Models\RamadanSeason;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class KhgtRamadanCalendarService
{
    public function __construct(
        private readonly KhgtApiClient $khgtClient,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Fetch official Ramadan start, end, Eid al-Fitr date, and exact duration (29 or 30 days)
     * for a given Hijri year from the Muhammadiyah KHGT annual calendar API.
     *
     * @return array{
     *     hijri_year: int,
     *     masehi_year: int,
     *     starts_on: string,
     *     ends_on: string,
     *     eid_fitri_date: string,
     *     duration_days: int,
     *     status_label: ?string,
     *     source: string,
     *     days: list<array{
     *         ramadan_day: int,
     *         gregorian_date: string,
     *         tarawih_date: string,
     *         is_friday: bool,
     *         pasaran: ?string
     *     }>
     * }
     */
    public function fetchRamadanForHijriYear(Mosque $mosque, int $hijriYear): array
    {
        $approxYear = (int) round($hijriYear * 0.970224 + 621.5643);
        $candidateYears = array_values(array_unique([$approxYear, $approxYear - 1, $approxYear + 1]));

        $lastError = null;

        foreach ($candidateYears as $masehiYear) {
            try {
                $payload = $this->khgtClient->fetchAnnualCalendar($mosque, $masehiYear);
            } catch (\Throwable $e) {
                $lastError = $e;

                continue;
            }

            $parsed = $this->parseAnnualPayloadForRamadan($payload, $hijriYear, $masehiYear);
            if ($parsed !== null) {
                $this->cacheRamadanCalendarDays($mosque, $parsed);

                return $parsed;
            }
        }

        $reason = $lastError !== null ? ' ('.$lastError->getMessage().')' : '';

        throw new RuntimeException("Data kalender Ramadhan {$hijriYear} H belum ditemukan pada API KHGT Muhammadiyah{$reason}.");
    }

    /**
     * Pure parser for KHGT `/api/calendar/{masehiYear}` JSON payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     hijri_year: int,
     *     masehi_year: int,
     *     starts_on: string,
     *     ends_on: string,
     *     eid_fitri_date: string,
     *     duration_days: int,
     *     status_label: ?string,
     *     source: string,
     *     days: list<array{
     *         ramadan_day: int,
     *         gregorian_date: string,
     *         tarawih_date: string,
     *         is_friday: bool,
     *         pasaran: ?string
     *     }>
     * }|null
     */
    public function parseAnnualPayloadForRamadan(array $payload, int $hijriYear, ?int $masehiYear = null): ?array
    {
        $months = $payload['data'] ?? null;
        if (! is_array($months) || $months === []) {
            return null;
        }

        $ramadanMonth = null;
        $syawalMonth = null;

        foreach ($months as $month) {
            if (! is_array($month)) {
                continue;
            }

            $mYear = isset($month['hijri_year']) ? (int) $month['hijri_year'] : 0;
            if ($mYear !== $hijriYear) {
                continue;
            }

            $name = strtolower(trim((string) ($month['hijri_month'] ?? $month['hijri_month_name'] ?? '')));

            if (in_array($name, ['ramadhan', 'ramadan'], true)) {
                $ramadanMonth = $month;
            } elseif (in_array($name, ['syawal', 'syawwal'], true)) {
                $syawalMonth = $month;
            }
        }

        if ($ramadanMonth === null) {
            return null;
        }

        $rawDays = $ramadanMonth['days'] ?? null;
        if (! is_array($rawDays)) {
            return null;
        }

        $parsedDays = [];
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

            $gregorian = CarbonImmutable::create($gYear, $gMonthZero + 1, $gDay);

            $parsedDays[$hDay] = [
                'ramadan_day' => $hDay,
                'gregorian_date' => $gregorian->format('Y-m-d'),
                'tarawih_date' => $gregorian->subDay()->format('Y-m-d'),
                'is_friday' => $gregorian->dayOfWeekIso === 5,
                'pasaran' => is_string($cell['pasaran'] ?? null) ? trim($cell['pasaran']) : null,
            ];
        }

        if (count($parsedDays) < 29 || count($parsedDays) > 30) {
            return null;
        }

        ksort($parsedDays);
        $orderedDays = array_values($parsedDays);
        foreach ($orderedDays as $idx => $slot) {
            if ($slot['ramadan_day'] !== $idx + 1) {
                return null;
            }
        }
        $firstDay = $orderedDays[0];
        $lastDay = $orderedDays[count($orderedDays) - 1];

        $eidFitriDate = CarbonImmutable::parse($lastDay['gregorian_date'])->addDay()->format('Y-m-d');
        if ($syawalMonth !== null && is_string($syawalMonth['tanggal_masehi'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $syawalMonth['tanggal_masehi']) === 1) {
            $eidFitriDate = $syawalMonth['tanggal_masehi'];
        }

        return [
            'hijri_year' => $hijriYear,
            'masehi_year' => $masehiYear ?? (int) substr($firstDay['gregorian_date'], 0, 4),
            'starts_on' => $firstDay['gregorian_date'],
            'ends_on' => $lastDay['gregorian_date'],
            'eid_fitri_date' => $eidFitriDate,
            'duration_days' => count($orderedDays),
            'status_label' => is_string($ramadanMonth['status'] ?? null) ? $ramadanMonth['status'] : null,
            'source' => is_string($ramadanMonth['source'] ?? null) ? $ramadanMonth['source'] : 'khgt',
            'days' => $orderedDays,
        ];
    }

    public function syncOrCreateSeason(
        Mosque $mosque,
        int $hijriYear,
        ?string $status = null,
        ?User $actor = null,
    ): RamadanSeason {
        $data = $this->fetchRamadanForHijriYear($mosque, $hijriYear);

        $season = DB::transaction(function () use ($mosque, $hijriYear, $status, $data): RamadanSeason {
            $existing = RamadanSeason::query()
                ->forMosque($mosque->id)
                ->where('hijri_year', $hijriYear)
                ->first();

            $payload = [
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'eid_fitri_date' => $data['eid_fitri_date'],
                'duration_days' => $data['duration_days'],
                'calendar_source' => 'khgt',
                'khgt_synced_at' => now()->utc(),
                'khgt_metadata' => [
                    'masehi_year' => $data['masehi_year'],
                    'status_label' => $data['status_label'],
                    'source' => $data['source'],
                    'days' => $data['days'],
                ],
            ];

            if ($existing !== null) {
                if ($status !== null) {
                    $payload['status'] = $status;
                }
                $existing->update($payload);
                $season = $existing->fresh();
            } else {
                $season = RamadanSeason::query()->create(array_merge($payload, [
                    'mosque_id' => $mosque->id,
                    'hijri_year' => $hijriYear,
                    'status' => $status ?? 'published',
                    'pre_ramadan_display_days' => 7,
                    'force_show_now' => false,
                    'tarawih_use_prayer_schedule' => true,
                    'tarawih_after_isya_minutes' => 90,
                    'tarawih_switch_time' => '21:00',
                    'kuliah_subuh_switch_time' => '06:15',
                    'buka_bersama_switch_time' => '18:30',
                ]));
            }

            $this->realignExistingScheduleDates($mosque, $season, $data['days']);

            return $season;
        });

        $this->audit->record(
            action: 'ramadan.season_khgt_synced',
            mosqueId: $mosque->id,
            actorUser: $actor,
            target: $season,
            after: [
                'hijri_year' => $hijriYear,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'eid_fitri_date' => $data['eid_fitri_date'],
                'duration_days' => $data['duration_days'],
            ],
        );

        return $season;
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function cacheRamadanCalendarDays(Mosque $mosque, array $parsed): void
    {
        $hijriYear = (int) $parsed['hijri_year'];
        $nowStr = now()->utc()->format('Y-m-d H:i:s');
        $rows = [];

        foreach ($parsed['days'] as $day) {
            $hDay = (int) $day['ramadan_day'];

            $rows[] = [
                'id' => (string) Str::ulid(),
                'mosque_id' => $mosque->id,
                'gregorian_date' => $day['gregorian_date'],
                'source' => 'khgt',
                'hijri_date' => "{$hDay} Ramadhan {$hijriYear} H",
                'hijri_day' => $hDay,
                'hijri_month_name' => 'Ramadhan',
                'hijri_year' => $hijriYear,
                'hijri_month' => 9,
                'source_payload' => json_encode([
                    'source' => $parsed['source'] ?? 'official_database',
                    'calendar_mode' => 'khgt_default',
                    'pasaran' => $day['pasaran'] ?? null,
                ], JSON_UNESCAPED_UNICODE),
                'verified_at' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }

        if ($rows !== []) {
            CalendarDay::query()->upsert(
                $rows,
                ['mosque_id', 'gregorian_date', 'source'],
                ['hijri_date', 'hijri_day', 'hijri_month_name', 'hijri_year', 'hijri_month', 'source_payload', 'verified_at', 'updated_at'],
            );
        }
    }

    /**
     * Keep existing keyed Ramadan day entries aligned when KHGT dates are refreshed.
     *
     * @param  list<array{ramadan_day: int, gregorian_date: string, tarawih_date: string, is_friday: bool, pasaran: ?string}>  $days
     */
    private function realignExistingScheduleDates(Mosque $mosque, RamadanSeason $season, array $days): void
    {
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $byDay = [];
        $fridaysByOrdinal = [];
        $fridayOrdinal = 1;
        foreach ($days as $day) {
            $byDay[$day['ramadan_day']] = $day;
            if ($day['is_friday']) {
                $fridaysByOrdinal[$fridayOrdinal] = $day;
                $fridayOrdinal++;
            }
        }

        $activities = RamadanActivity::query()
            ->where('ramadan_season_id', $season->id)
            ->whereNotNull('ramadan_day')
            ->whereIn('activity_type', [
                RamadanActivityType::Tarawih->value,
                RamadanActivityType::KuliahSubuh->value,
            ])
            ->get();

        foreach ($activities as $act) {
            $slot = $byDay[(int) $act->ramadan_day] ?? null;
            if ($slot === null) {
                // Season shortened (e.g. 30 -> 29 days): archive orphaned extra-day entry so it does not appear on Eid
                $act->update(['status' => 'draft']);

                continue;
            }

            $targetDate = $act->activity_type === RamadanActivityType::Tarawih
                ? $slot['tarawih_date']
                : $slot['gregorian_date'];

            if ($act->date->format('Y-m-d') === $targetDate) {
                continue;
            }

            $timeLocal = $act->starts_at->setTimezone($tz)->format('H:i');
            $act->update([
                'date' => $targetDate,
                'starts_at' => CarbonImmutable::parse("{$targetDate} {$timeLocal}", $tz)->utc(),
            ]);
        }

        $fridayActivities = RamadanActivity::query()
            ->where('ramadan_season_id', $season->id)
            ->where('activity_type', RamadanActivityType::FridayIftarGathering->value)
            ->orderBy('ramadan_day')
            ->orderBy('date')
            ->get();

        foreach ($fridayActivities as $idx => $act) {
            $slot = $fridaysByOrdinal[$idx + 1] ?? null;
            if ($slot === null) {
                $act->update(['status' => 'draft']);

                continue;
            }

            $targetDate = $slot['gregorian_date'];
            $timeLocal = $act->starts_at->setTimezone($tz)->format('H:i');
            $act->update([
                'ramadan_day' => $slot['ramadan_day'],
                'date' => $targetDate,
                'starts_at' => CarbonImmutable::parse("{$targetDate} {$timeLocal}", $tz)->utc(),
            ]);
        }
    }
}

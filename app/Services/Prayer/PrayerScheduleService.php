<?php

namespace App\Services\Prayer;

use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\PrayerSchedule;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\MosqueTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class PrayerScheduleService
{
    public function __construct(
        private readonly KhgtApiClient $khgtClient,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return array{synced: int, skipped: int}
     */
    public function syncFromKhgt(Mosque $mosque, ?CarbonImmutable $fromDate = null, ?int $days = null, ?User $actor = null): array
    {
        $rule = $mosque->prayerRule;

        if ($rule === null) {
            throw new RuntimeException('Mosque coordinates must be configured before syncing prayer schedules.');
        }

        $latitude = $rule->latitude ?? $mosque->latitude ?? config('masjid.khgt.default_latitude');
        $longitude = $rule->longitude ?? $mosque->longitude ?? config('masjid.khgt.default_longitude');

        if ($latitude === null || $longitude === null) {
            throw new RuntimeException('Mosque coordinates must be configured before syncing prayer schedules.');
        }

        $timezone = MosqueTimezone::validate($rule->timezone ?: $mosque->timezone);
        $start = ($fromDate ?? CarbonImmutable::now($timezone))->startOfDay();
        $rangeDays = min(
            (int) config('masjid.khgt.max_range_days', 366),
            max(1, $days ?? (int) config('masjid.khgt.preload_days', 90))
        );
        $end = $start->addDays($rangeDays - 1);

        $payload = $this->khgtClient->fetchSchedules(
            mosque: $mosque,
            lat: (float) $latitude,
            lng: (float) $longitude,
            startDate: $start->format('Y-m-d'),
            endDate: $end->format('Y-m-d'),
        );

        $result = $this->persistNormalizedKhgtPayload($mosque, $rule, $payload, $actor);

        $this->audit->record(
            action: 'prayer.schedule_synced',
            mosqueId: $mosque->id,
            actorUser: $actor,
            after: [
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'synced' => $result['synced'],
                'skipped' => $result['skipped'],
            ],
        );

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{synced: int, skipped: int}
     */
    public function persistNormalizedKhgtPayload(Mosque $mosque, PrayerRule $rule, array $payload, ?User $actor = null): array
    {
        $rows = $payload['data'] ?? null;

        if (! is_array($rows) || $rows === []) {
            throw new InvalidArgumentException('KHGT response contains no schedule rows.');
        }

        $timezone = MosqueTimezone::validate($rule->timezone ?: $mosque->timezone);
        $synced = 0;
        $skipped = 0;
        $seenDates = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $skipped++;

                continue;
            }

            $localDate = $row['tanggal'] ?? $row['date'] ?? null;

            if (! is_string($localDate) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $localDate, $dm) !== 1 || ! checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1]) || isset($seenDates[$localDate])) {
                $skipped++;

                continue;
            }

            $seenDates[$localDate] = true;

            try {
                $normalized = $this->normalizeRow($row, $localDate, $timezone, $rule);
            } catch (InvalidArgumentException) {
                $skipped++;

                continue;
            }

            $wasWritten = DB::transaction(function () use ($mosque, $localDate, $timezone, $normalized, $row, $actor): bool {
                Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

                $existingManual = PrayerSchedule::query()
                    ->forMosque($mosque->id)
                    ->whereDate('local_date', $localDate)
                    ->where('is_current', true)
                    ->where('is_manual_override', true)
                    ->exists();

                if ($existingManual) {
                    return false;
                }

                $maxVersion = (int) PrayerSchedule::query()
                    ->forMosque($mosque->id)
                    ->whereDate('local_date', $localDate)
                    ->max('source_version');

                PrayerSchedule::query()
                    ->forMosque($mosque->id)
                    ->whereDate('local_date', $localDate)
                    ->where('is_current', true)
                    ->update(['is_current' => false]);

                $sourceHost = (string) (parse_url((string) config('masjid.khgt.base_url', 'https://api-khgt.muhammadiyah.or.id'), PHP_URL_HOST) ?: 'api-khgt.muhammadiyah.or.id');

                PrayerSchedule::query()->create([
                    'mosque_id' => $mosque->id,
                    'local_date' => $localDate,
                    'timezone' => $timezone,
                    'source' => 'khgt',
                    'source_version' => $maxVersion + 1,
                    'source_reference' => $sourceHost,
                    'imsak_time' => $normalized['times']['imsak'],
                    'subuh_time' => $normalized['times']['subuh'],
                    'syuruq_time' => $normalized['times']['syuruq'],
                    'dhuha_time' => $normalized['times']['dhuha'],
                    'dzuhur_time' => $normalized['times']['dzuhur'],
                    'ashar_time' => $normalized['times']['ashar'],
                    'maghrib_time' => $normalized['times']['maghrib'],
                    'isya_time' => $normalized['times']['isya'],
                    'subuh_at_utc' => $normalized['utc']['subuh'],
                    'dzuhur_at_utc' => $normalized['utc']['dzuhur'],
                    'ashar_at_utc' => $normalized['utc']['ashar'],
                    'maghrib_at_utc' => $normalized['utc']['maghrib'],
                    'isya_at_utc' => $normalized['utc']['isya'],
                    'derived_fields' => $normalized['derived_fields'],
                    'verification_status' => 'verified',
                    'raw_payload' => $row,
                    'checksum' => hash('sha256', (string) json_encode($normalized['times'])),
                    'fetched_at' => now()->utc(),
                    'verified_at' => now()->utc(),
                    'verified_by' => $actor?->id,
                    'is_manual_override' => false,
                    'is_current' => true,
                ]);

                return true;
            });

            if ($wasWritten) {
                $synced++;
            } else {
                $skipped++;
            }
        }

        if ($synced === 0) {
            throw new InvalidArgumentException('No valid prayer schedule rows passed validation.');
        }

        return ['synced' => $synced, 'skipped' => $skipped];
    }

    /**
     * @param  array<string, string>  $times
     */
    public function overrideDate(Mosque $mosque, string $localDate, array $times, string $reason, User $actor): PrayerSchedule
    {
        $timezone = MosqueTimezone::validate($mosque->prayerRule?->timezone ?: $mosque->timezone);
        $validatedTimes = $this->validateTimesMonotonic($times, $localDate, $timezone);

        $before = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->whereDate('local_date', $localDate)
            ->where('is_current', true)
            ->first();

        $schedule = DB::transaction(function () use ($mosque, $localDate, $timezone, $validatedTimes, $reason, $actor): PrayerSchedule {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

            $maxVersion = (int) PrayerSchedule::query()
                ->forMosque($mosque->id)
                ->whereDate('local_date', $localDate)
                ->max('source_version');

            PrayerSchedule::query()
                ->forMosque($mosque->id)
                ->whereDate('local_date', $localDate)
                ->where('is_current', true)
                ->update(['is_current' => false]);

            return PrayerSchedule::query()->create([
                'mosque_id' => $mosque->id,
                'local_date' => $localDate,
                'timezone' => $timezone,
                'source' => 'manual_override',
                'source_version' => $maxVersion + 1,
                'source_reference' => 'manual_admin_override',
                'imsak_time' => $validatedTimes['times']['imsak'],
                'subuh_time' => $validatedTimes['times']['subuh'],
                'syuruq_time' => $validatedTimes['times']['syuruq'],
                'dhuha_time' => $validatedTimes['times']['dhuha'],
                'dzuhur_time' => $validatedTimes['times']['dzuhur'],
                'ashar_time' => $validatedTimes['times']['ashar'],
                'maghrib_time' => $validatedTimes['times']['maghrib'],
                'isya_time' => $validatedTimes['times']['isya'],
                'subuh_at_utc' => $validatedTimes['utc']['subuh'],
                'dzuhur_at_utc' => $validatedTimes['utc']['dzuhur'],
                'ashar_at_utc' => $validatedTimes['utc']['ashar'],
                'maghrib_at_utc' => $validatedTimes['utc']['maghrib'],
                'isya_at_utc' => $validatedTimes['utc']['isya'],
                'derived_fields' => [],
                'verification_status' => 'verified',
                'raw_payload' => ['manual_times' => $validatedTimes['times'], 'reason' => $reason],
                'checksum' => hash('sha256', (string) json_encode($validatedTimes['times'])),
                'fetched_at' => now()->utc(),
                'verified_at' => now()->utc(),
                'verified_by' => $actor->id,
                'is_manual_override' => true,
                'is_current' => true,
                'override_reason' => $reason,
                'overridden_by' => $actor->id,
            ]);
        });

        $this->audit->record(
            action: 'prayer.schedule_overridden',
            mosqueId: $mosque->id,
            actorUser: $actor,
            target: $schedule,
            before: $before?->orderedTimesArray(),
            after: array_merge($schedule->orderedTimesArray(), ['override_reason' => $reason]),
        );

        return $schedule;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{times: array<string, string>, utc: array<string, CarbonImmutable>, derived_fields: array<string, array<string, mixed>>}
     */
    public function normalizeRow(array $row, string $localDate, string $timezone, PrayerRule $rule): array
    {
        $jadwal = $row['jadwal'] ?? $row['times'] ?? $row;

        if (! is_array($jadwal)) {
            throw new InvalidArgumentException('Missing prayer times object.');
        }

        $rawMap = [
            'imsak' => $jadwal['imsak'] ?? null,
            'subuh' => $jadwal['shubuh'] ?? $jadwal['subuh'] ?? $jadwal['fajr'] ?? null,
            'syuruq' => $jadwal['terbit'] ?? $jadwal['syuruq'] ?? $jadwal['sunrise'] ?? null,
            'dhuha' => $jadwal['dhuha'] ?? null,
            'dzuhur' => $jadwal['dhuhur'] ?? $jadwal['dzuhur'] ?? $jadwal['dhuhr'] ?? null,
            'ashar' => $jadwal['ashar'] ?? $jadwal['asr'] ?? null,
            'maghrib' => $jadwal['magrib'] ?? $jadwal['maghrib'] ?? null,
            'isya' => $jadwal['isya'] ?? $jadwal['isha'] ?? null,
        ];

        foreach (['subuh', 'syuruq', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $requiredKey) {
            if (! is_string($rawMap[$requiredKey]) || preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $rawMap[$requiredKey]) !== 1) {
                throw new InvalidArgumentException("Missing or invalid required prayer time: {$requiredKey}");
            }
        }

        $derived = [];

        if (! is_string($rawMap['imsak']) || preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $rawMap['imsak']) !== 1) {
            if (! $rule->derive_imsak_fallback) {
                throw new InvalidArgumentException('Imsak time missing and fallback derivation disabled.');
            }
            $subuhLocal = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$localDate} ".substr((string) $rawMap['subuh'], 0, 5), $timezone);
            $imsakDt = $subuhLocal->subMinutes($rule->imsak_offset_minutes);
            if ($imsakDt->format('Y-m-d') !== $localDate) {
                $imsakDt = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$localDate} 00:00", $timezone);
            }
            $rawMap['imsak'] = $imsakDt->format('H:i');
            $derived['imsak'] = ['is_derived' => true, 'derivation_rule' => "subuh - {$rule->imsak_offset_minutes}m"];
        }

        if (! is_string($rawMap['dhuha']) || preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $rawMap['dhuha']) !== 1) {
            if (! $rule->derive_dhuha_fallback) {
                throw new InvalidArgumentException('Dhuha time missing and fallback derivation disabled.');
            }
            $syuruqLocal = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$localDate} ".substr((string) $rawMap['syuruq'], 0, 5), $timezone);
            $rawMap['dhuha'] = $syuruqLocal->addMinutes($rule->dhuha_offset_minutes)->format('H:i');
            $derived['dhuha'] = ['is_derived' => true, 'derivation_rule' => "syuruq + {$rule->dhuha_offset_minutes}m"];
        }

        $corrections = $rule->correction_minutes ?? [];
        $adjusted = [];

        foreach ($rawMap as $key => $timeStr) {
            $hm = substr((string) $timeStr, 0, 5);
            $dt = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$localDate} {$hm}", $timezone);
            $offset = (int) ($corrections[$key] ?? 0);

            if ($offset !== 0) {
                $candidate = $dt->addMinutes($offset);
                if ($candidate->format('Y-m-d') === $localDate) {
                    $dt = $candidate;
                } elseif ($offset > 0) {
                    $dt = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$localDate} 23:59", $timezone);
                } else {
                    $dt = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$localDate} 00:00", $timezone);
                }
            }

            $adjusted[$key] = $dt->format('H:i');
        }

        $validated = $this->validateTimesMonotonic($adjusted, $localDate, $timezone);
        $validated['derived_fields'] = $derived;

        return $validated;
    }

    /**
     * @param  array<string, string>  $times
     * @return array{times: array<string, string>, utc: array<string, CarbonImmutable>}
     */
    private function validateTimesMonotonic(array $times, string $localDate, string $timezone): array
    {
        $order = ['imsak', 'subuh', 'syuruq', 'dhuha', 'dzuhur', 'ashar', 'maghrib', 'isya'];
        $previous = null;
        $cleanTimes = [];
        $instants = [];

        foreach ($order as $key) {
            $raw = $times[$key] ?? null;

            if (! is_string($raw) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', substr($raw, 0, 5)) !== 1) {
                throw new InvalidArgumentException("Invalid HH:MM time for {$key}");
            }

            $hm = substr($raw, 0, 5);
            $utc = MosqueTimezone::localDateTimeToUtc($localDate, $hm, $timezone);

            if ($previous !== null && $utc->lte($previous)) {
                throw new InvalidArgumentException("Prayer times must be strictly monotonic; {$key} ({$hm}) is out of order.");
            }

            $previous = $utc;
            $cleanTimes[$key] = $hm;
            $instants[$key] = $utc;
        }

        return [
            'times' => $cleanTimes,
            'utc' => [
                'subuh' => $instants['subuh'],
                'dzuhur' => $instants['dzuhur'],
                'ashar' => $instants['ashar'],
                'maghrib' => $instants['maghrib'],
                'isya' => $instants['isya'],
            ],
        ];
    }
}

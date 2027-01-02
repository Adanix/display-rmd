<?php

namespace App\Services\Prayer;

use App\Jobs\SyncPrayerSchedules;
use App\Models\IntegrationSyncLog;
use App\Models\Mosque;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class KhgtDailySyncService
{
    public function __construct(private readonly CalendarService $calendarService) {}

    public function isDueToday(Mosque $mosque, ?CarbonInterface $nowUtc = null, bool $ignoreAutoFlag = false): bool
    {
        if (! $ignoreAutoFlag && ! (bool) config('masjid.khgt.auto_sync_enabled', true)) {
            return false;
        }

        $mosque->loadMissing('prayerRule');
        $rule = $mosque->prayerRule;

        if ($rule === null) {
            return false;
        }

        $source = $rule->source ?? $mosque->calendar_policy ?? 'khgt';
        if ($source === 'manual') {
            return false;
        }

        $latitude = $rule->latitude ?? $mosque->latitude ?? config('masjid.khgt.default_latitude');
        $longitude = $rule->longitude ?? $mosque->longitude ?? config('masjid.khgt.default_longitude');
        if ($latitude === null || $longitude === null) {
            return false;
        }

        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : CarbonImmutable::now('UTC');
        $tz = $this->resolveTimezone($mosque);
        $localNow = $now->setTimezone($tz);
        $todayLocal = $localNow->format('Y-m-d');

        if (Cache::has($this->syncedTodayCacheKey($mosque->id, $todayLocal))) {
            return false;
        }

        if (Cache::has($this->cooldownCacheKey($mosque->id))) {
            return false;
        }

        if ($this->isScheduleSyncedToday($mosque, $now) && $this->isCalendarReadyForToday($mosque, $now)) {
            $this->markSyncedToday($mosque, $now);

            return false;
        }

        return true;
    }

    public function isScheduleSyncedToday(Mosque $mosque, ?CarbonInterface $nowUtc = null): bool
    {
        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : CarbonImmutable::now('UTC');
        $localNow = $now->setTimezone($this->resolveTimezone($mosque));
        $localDayStartUtc = $localNow->startOfDay()->utc();

        return IntegrationSyncLog::query()
            ->where('mosque_id', $mosque->id)
            ->where('provider', 'khgt')
            ->where('operation', 'schedules.range')
            ->where('status', 'success')
            ->where('completed_at', '>=', $localDayStartUtc)
            ->exists();
    }

    public function isCalendarReadyForToday(Mosque $mosque, ?CarbonInterface $nowUtc = null): bool
    {
        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : CarbonImmutable::now('UTC');
        $localNow = $now->setTimezone($this->resolveTimezone($mosque));
        $todayLocal = $localNow->format('Y-m-d');
        $tomorrowLocal = $localNow->addDay()->format('Y-m-d');

        if ($this->calendarService->hasOfficialCoverage($mosque, $todayLocal, $tomorrowLocal)) {
            return true;
        }

        $localDayStartUtc = $localNow->startOfDay()->utc();

        return IntegrationSyncLog::query()
            ->where('mosque_id', $mosque->id)
            ->where('provider', 'khgt')
            ->where('operation', 'calendar.today')
            ->where('status', 'success')
            ->where('completed_at', '>=', $localDayStartUtc)
            ->exists();
    }

    public function triggerAfterResponseIfDue(Mosque $mosque, ?CarbonInterface $nowUtc = null): bool
    {
        if (! $this->isDueToday($mosque, $nowUtc)) {
            return false;
        }

        if (! Cache::add($this->inFlightCacheKey($mosque->id), true, 180)) {
            return false;
        }

        SyncPrayerSchedules::dispatchAfterResponse($mosque->id, null, true);

        return true;
    }

    public function markSyncedToday(Mosque $mosque, ?CarbonInterface $nowUtc = null): void
    {
        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : CarbonImmutable::now('UTC');
        $tz = $this->resolveTimezone($mosque);
        $localNow = $now->setTimezone($tz);
        $todayLocal = $localNow->format('Y-m-d');
        $ttlSeconds = max(300, (int) $now->diffInSeconds($localNow->endOfDay()->addMinutes(5)->utc(), false));

        Cache::put($this->syncedTodayCacheKey($mosque->id, $todayLocal), true, $ttlSeconds);
        Cache::forget($this->cooldownCacheKey($mosque->id));
    }

    public function markSyncFailed(Mosque $mosque): void
    {
        $retryMinutes = max(1, (int) config('masjid.khgt.auto_sync_retry_minutes', 15));
        Cache::put($this->cooldownCacheKey($mosque->id), true, $retryMinutes * 60);
    }

    public function clearInFlight(Mosque $mosque): void
    {
        Cache::forget($this->inFlightCacheKey($mosque->id));
    }

    public function syncedTodayCacheKey(string $mosqueId, string $localDate): string
    {
        return "mdis_khgt_daily_synced:{$mosqueId}:{$localDate}";
    }

    public function cooldownCacheKey(string $mosqueId): string
    {
        return "mdis_khgt_daily_cooldown:{$mosqueId}";
    }

    public function inFlightCacheKey(string $mosqueId): string
    {
        return "mdis_khgt_daily_inflight:{$mosqueId}";
    }

    private function resolveTimezone(Mosque $mosque): string
    {
        return $mosque->prayerRule?->timezone
            ?: ($mosque->timezone ?: (string) config('masjid.default_timezone', 'Asia/Jakarta'));
    }
}

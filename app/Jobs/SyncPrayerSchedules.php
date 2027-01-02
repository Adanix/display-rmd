<?php

namespace App\Jobs;

use App\Models\Mosque;
use App\Models\PrayerSchedule;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Prayer\CalendarService;
use App\Services\Prayer\KhgtDailySyncService;
use App\Services\Prayer\PrayerScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncPrayerSchedules implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var list<int> */
    public array $backoff = [15, 60];

    public function __construct(
        public readonly ?string $mosqueId = null,
        public readonly ?int $days = null,
        public readonly bool $onlyIfDue = false,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('sync-prayer:'.($this->mosqueId ?? 'all')))->expireAfter(240),
        ];
    }

    public function handle(
        PrayerScheduleService $scheduleService,
        CalendarService $calendarService,
        DisplaySnapshotService $snapshotService,
        KhgtDailySyncService $dailySync,
    ): void {
        $query = Mosque::query()->where('is_active', true)->with('prayerRule');

        if ($this->mosqueId !== null) {
            $query->where('id', $this->mosqueId);
        }

        $retainDays = max(7, (int) config('masjid.khgt.retain_history_days', 30));

        foreach ($query->get() as $mosque) {
            try {
                if ($this->onlyIfDue && ! $dailySync->isDueToday($mosque, ignoreAutoFlag: true)) {
                    continue;
                }

                $source = $mosque->prayerRule?->source ?? $mosque->calendar_policy ?? 'khgt';
                $shouldPublish = false;

                if ($source !== 'manual') {
                    $scheduleOk = $this->onlyIfDue && $dailySync->isScheduleSyncedToday($mosque);
                    if (! $scheduleOk) {
                        try {
                            $scheduleService->syncFromKhgt($mosque, days: $this->days);
                            $scheduleOk = true;
                            $shouldPublish = true;
                        } catch (Throwable $e) {
                            Log::warning('Scheduled KHGT prayer sync failed; retaining last verified schedule.', [
                                'mosque_id' => $mosque->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    $calendarOk = false;
                    try {
                        $syncedCalendar = $calendarService->syncTodayFromKhgt($mosque);
                        $calendarOk = $syncedCalendar !== null;
                        if ($calendarOk) {
                            $shouldPublish = true;
                        }
                    } catch (Throwable $e) {
                        Log::warning('Scheduled KHGT calendar sync failed.', [
                            'mosque_id' => $mosque->id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    if ($scheduleOk && $calendarOk) {
                        $dailySync->markSyncedToday($mosque);
                    } else {
                        $dailySync->markSyncFailed($mosque);
                    }
                }

                try {
                    $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
                    $cutoffDate = CarbonImmutable::now($tz)->subDays($retainDays)->format('Y-m-d');
                    PrayerSchedule::query()
                        ->forMosque($mosque->id)
                        ->whereDate('local_date', '<', $cutoffDate)
                        ->delete();
                } catch (Throwable $e) {
                    Log::warning('Failed to prune old prayer schedules.', [
                        'mosque_id' => $mosque->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                if ($shouldPublish) {
                    try {
                        $snapshotService->publish($mosque);
                    } catch (Throwable $e) {
                        Log::warning('Failed to publish snapshot after scheduled prayer sync.', [
                            'mosque_id' => $mosque->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            } finally {
                $dailySync->clearInFlight($mosque);
            }
        }
    }
}

<?php

namespace App\Jobs;

use App\Models\Mosque;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Prayer\CalendarService;
use App\Services\Prayer\PrayerScheduleService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncPrayerSchedules implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ?string $mosqueId = null,
        public readonly ?int $days = null,
    ) {}

    public function handle(
        PrayerScheduleService $scheduleService,
        CalendarService $calendarService,
        DisplaySnapshotService $snapshotService,
    ): void {
        $query = Mosque::query()->where('is_active', true)->with('prayerRule');

        if ($this->mosqueId !== null) {
            $query->where('id', $this->mosqueId);
        }

        foreach ($query->get() as $mosque) {
            try {
                $scheduleService->syncFromKhgt($mosque, days: $this->days);
                $calendarService->syncTodayFromKhgt($mosque);
                $snapshotService->publish($mosque);
            } catch (Throwable $e) {
                Log::warning('Scheduled KHGT prayer sync failed; retaining last verified schedule.', [
                    'mosque_id' => $mosque->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IntegrationSyncLog;
use App\Models\Mosque;
use App\Models\PrayerSchedule;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Prayer\CalendarService;
use App\Services\Prayer\KhgtDailySyncService;
use App\Services\Prayer\PrayerScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class PrayerScheduleController extends Controller
{
    public function __construct(
        private readonly PrayerScheduleService $scheduleService,
        private readonly CalendarService $calendarService,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly KhgtDailySyncService $dailySync,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $today = now($tz)->format('Y-m-d');

        $schedules = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->where('is_current', true)
            ->whereDate('local_date', '>=', $today)
            ->orderBy('local_date')
            ->paginate(14)
            ->withQueryString();

        $lastSync = IntegrationSyncLog::query()
            ->forMosque($mosque->id)
            ->where('provider', 'khgt')
            ->orderByDesc('started_at')
            ->first();

        return view('admin.prayer.schedule', [
            'schedules' => $schedules,
            'lastSync' => $lastSync,
            'todayLocal' => $today,
            'rule' => $mosque->prayerRule,
        ]);
    }

    public function sync(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $days = (int) $request->input('days', 30);

        try {
            $result = $this->scheduleService->syncFromKhgt($mosque, days: min(366, max(1, $days)), actor: $user);
        } catch (Throwable) {
            return back()->with('warning', __('masjid.messages.prayer_sync_failed'));
        }

        $calendarOk = false;
        try {
            $calendarOk = $this->calendarService->syncTodayFromKhgt($mosque) !== null;
        } catch (Throwable $e) {
            Log::warning('Calendar sync failed after prayer schedule sync.', [
                'mosque_id' => $mosque->id,
                'error' => $e->getMessage(),
            ]);
        }

        if ($calendarOk) {
            $this->dailySync->markSyncedToday($mosque);
        } else {
            $this->dailySync->markSyncFailed($mosque);
        }

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.prayer_sync_success')." ({$result['synced']} hari)");
    }

    public function override(Request $request, string $date): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dm) !== 1 || ! checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) {
            return back()->withInput()->withErrors(['reason' => 'Tanggal jadwal sholat tidak valid.']);
        }

        $validated = $request->validate([
            'imsak' => ['required', 'date_format:H:i'],
            'subuh' => ['required', 'date_format:H:i'],
            'syuruq' => ['required', 'date_format:H:i'],
            'dhuha' => ['required', 'date_format:H:i'],
            'dzuhur' => ['required', 'date_format:H:i'],
            'ashar' => ['required', 'date_format:H:i'],
            'maghrib' => ['required', 'date_format:H:i'],
            'isya' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        try {
            $this->scheduleService->overrideDate(
                mosque: $mosque,
                localDate: $date,
                times: collect($validated)->only(['imsak', 'subuh', 'syuruq', 'dhuha', 'dzuhur', 'ashar', 'maghrib', 'isya'])->all(),
                reason: $validated['reason'],
                actor: $user,
            );

            $this->snapshotService->publish($mosque, $user);

            return back()->with('status', __('masjid.messages.saved'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['reason' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['reason' => 'Gagal menyimpan koreksi jadwal sholat.']);
        }
    }
}

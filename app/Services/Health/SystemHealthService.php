<?php

namespace App\Services\Health;

use App\Enums\DeviceStatus;
use App\Models\CalendarDay;
use App\Models\IntegrationSyncLog;
use App\Models\Mosque;
use App\Models\PrayerSchedule;
use App\Models\TvDevice;
use App\Services\Prayer\CalendarService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SystemHealthService
{
    public function __construct(private readonly CalendarService $calendarService) {}

    /**
     * @return array<string, mixed>
     */
    public function report(Mosque $mosque): array
    {
        $dbHealthy = true;
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $dbHealthy = false;
        }

        $cacheHealthy = true;
        try {
            $probeKey = 'mdis_health_probe:'.$mosque->id;
            Cache::put($probeKey, 'ok', 10);
            $cacheHealthy = Cache::get($probeKey) === 'ok';
        } catch (Throwable) {
            $cacheHealthy = false;
        }

        $storageHealthy = true;
        try {
            $disk = (string) config('masjid.media.disk', 'local');
            $storage = Storage::disk($disk);
            $probePath = '.health_probe_'.Str::random(8);
            $wrote = $storage->put($probePath, 'ok');
            $readOk = $wrote && $storage->get($probePath) === 'ok';
            $storage->delete($probePath);
            $storageHealthy = $readOk;
        } catch (Throwable) {
            $storageHealthy = false;
        }

        $failedJobs = 0;
        $pendingJobs = 0;
        $lastSuccessSync = null;
        $lastFailedSync = null;
        $todayVerified = false;
        $coverageEnd = null;
        $calendarTodayVerified = false;
        $calendarCoverageEnd = null;
        $activeOverrides = 0;
        $deviceCounts = [
            'online' => 0,
            'degraded' => 0,
            'offline' => 0,
            'revoked' => 0,
            'total' => 0,
        ];

        if ($dbHealthy) {
            $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
            $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;

            $lastSuccessSync = IntegrationSyncLog::query()
                ->forMosque($mosque->id)
                ->where('provider', 'khgt')
                ->where('status', 'success')
                ->orderByDesc('completed_at')
                ->first();

            $lastFailedSync = IntegrationSyncLog::query()
                ->forMosque($mosque->id)
                ->where('provider', 'khgt')
                ->where('status', 'failed')
                ->orderByDesc('started_at')
                ->first();

            $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
            $localNow = now($tz);
            $todayLocal = $localNow->format('Y-m-d');
            $tomorrowLocal = $localNow->copy()->addDay()->format('Y-m-d');

            $todayVerified = PrayerSchedule::query()
                ->forMosque($mosque->id)
                ->whereDate('local_date', $todayLocal)
                ->currentVerified()
                ->exists();

            $coverageEnd = PrayerSchedule::query()
                ->forMosque($mosque->id)
                ->currentVerified()
                ->whereDate('local_date', '>=', $todayLocal)
                ->max('local_date');

            $calendarTodayVerified = $this->calendarService->hasOfficialCoverage($mosque, $todayLocal, $tomorrowLocal);

            $calendarCoverageEnd = CalendarDay::query()
                ->forMosque($mosque->id)
                ->whereDate('gregorian_date', '>=', $todayLocal)
                ->max('gregorian_date');

            $activeOverrides = PrayerSchedule::query()
                ->forMosque($mosque->id)
                ->where('is_current', true)
                ->where('is_manual_override', true)
                ->whereDate('local_date', '>=', $todayLocal)
                ->count();

            $devices = TvDevice::query()->forMosque($mosque->id)->get();
            $deviceCounts['total'] = $devices->count();

            foreach ($devices as $device) {
                $computed = $device->computedStatus();
                match ($computed) {
                    DeviceStatus::Online => $deviceCounts['online']++,
                    DeviceStatus::Degraded => $deviceCounts['degraded']++,
                    DeviceStatus::Offline, DeviceStatus::PairingPending => $deviceCounts['offline']++,
                    DeviceStatus::Revoked => $deviceCounts['revoked']++,
                };
            }
        }

        $activeDeviceCount = $deviceCounts['total'] - $deviceCounts['revoked'];

        $issues = [];
        if (! $dbHealthy) {
            $issues[] = 'Koneksi basis data bermasalah.';
        }
        if (! $cacheHealthy) {
            $issues[] = 'Layanan cache tidak merespons.';
        }
        if (! $storageHealthy) {
            $issues[] = 'Penyimpanan media tidak dapat ditulis/diakses.';
        }
        if ($dbHealthy && ! $todayVerified) {
            $issues[] = __('masjid.messages.stale_schedule');
        }
        if ($dbHealthy && ! $calendarTodayVerified && ($mosque->prayerRule?->source ?? $mosque->calendar_policy ?? 'khgt') !== 'manual') {
            $issues[] = 'Data kalender Hijriah resmi KHGT untuk hari ini/besok belum tersinkron; layar TV sementara memakai perhitungan cadangan.';
        }
        if ($failedJobs > 0) {
            $issues[] = "Terdapat {$failedJobs} antrean pekerjaan gagal.";
        }
        if ($activeDeviceCount > 0 && $deviceCounts['online'] === 0 && $deviceCounts['degraded'] === 0) {
            $issues[] = 'Semua perangkat TV aktif sedang offline.';
        }

        return [
            'overall' => $issues === [] ? 'healthy' : 'warning',
            'issues' => $issues,
            'app_version' => (string) config('masjid.app_version', '1.0.0'),
            'php_version' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
            'laravel_version' => app()->version(),
            'services' => [
                'database' => $dbHealthy,
                'cache' => $cacheHealthy,
                'storage' => $storageHealthy,
                'pending_jobs' => $pendingJobs,
                'failed_jobs' => $failedJobs,
            ],
            'khgt' => [
                'last_success_at' => $lastSuccessSync?->completed_at,
                'last_failure_at' => $lastFailedSync?->started_at,
                'last_error_code' => $lastFailedSync?->error_code,
                'today_verified' => $todayVerified,
                'coverage_until' => $coverageEnd,
                'calendar_today_verified' => $calendarTodayVerified,
                'calendar_coverage_until' => $calendarCoverageEnd,
                'active_overrides' => $activeOverrides,
            ],
            'devices' => $deviceCounts,
        ];
    }
}

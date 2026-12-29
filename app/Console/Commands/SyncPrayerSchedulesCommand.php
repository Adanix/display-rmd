<?php

namespace App\Console\Commands;

use App\Jobs\SyncPrayerSchedules;
use Illuminate\Console\Command;

class SyncPrayerSchedulesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'masjid:sync-prayer-schedules
        {--mosque= : ID masjid tertentu}
        {--days= : Jumlah hari jadwal ke depan yang disinkronkan}
        {--if-due : Hanya sinkronkan masjid yang belum tersinkron hari ini}
        {--force : Paksa sinkronisasi ulang meski hari ini sudah berhasil}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi jadwal sholat dan kalender Hijriah harian dari API KHGT Muhammadiyah secara langsung.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $mosqueOption = $this->option('mosque');
        $mosqueId = is_string($mosqueOption) && trim($mosqueOption) !== '' ? trim($mosqueOption) : null;

        $daysOption = $this->option('days');
        $days = is_numeric($daysOption) ? max(1, min(366, (int) $daysOption)) : null;

        $onlyIfDue = (bool) $this->option('if-due') && ! (bool) $this->option('force');

        SyncPrayerSchedules::dispatchSync($mosqueId, $days, $onlyIfDue);

        $this->info('Sinkronisasi jadwal sholat KHGT selesai dijalankan.');

        return self::SUCCESS;
    }
}

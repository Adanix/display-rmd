<?php

use App\Jobs\ExpirePublishedContent;
use App\Jobs\PurgeExpiredPairingCodes;
use App\Jobs\SyncMosqueWeather;
use App\Jobs\SyncPrayerSchedules;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new SyncPrayerSchedules)
    ->dailyAt('02:00')
    ->timezone((string) config('masjid.default_timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

Schedule::job(new SyncMosqueWeather)
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::job(new ExpirePublishedContent)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new PurgeExpiredPairingCodes)
    ->hourly()
    ->withoutOverlapping();

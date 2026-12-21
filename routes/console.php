<?php

use App\Jobs\ExpirePublishedContent;
use App\Jobs\PublishScheduledContent;
use App\Jobs\PurgeExpiredPairingCodes;
use App\Jobs\SyncPrayerSchedules;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new SyncPrayerSchedules)
    ->dailyAt('02:00')
    ->timezone((string) config('masjid.default_timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

Schedule::job(new PublishScheduledContent)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new ExpirePublishedContent)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new PurgeExpiredPairingCodes)
    ->hourly()
    ->withoutOverlapping();

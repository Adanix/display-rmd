<?php

use App\Jobs\ExpirePublishedContent;
use App\Jobs\PurgeExpiredPairingCodes;
use Illuminate\Support\Facades\Schedule;

Schedule::command('masjid:sync-prayer-schedules --if-due')
    ->dailyAt('00:05')
    ->timezone((string) config('masjid.default_timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

Schedule::command('masjid:sync-prayer-schedules --if-due')
    ->hourly()
    ->timezone((string) config('masjid.default_timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

Schedule::job(new ExpirePublishedContent)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new PurgeExpiredPairingCodes)
    ->hourly()
    ->withoutOverlapping();

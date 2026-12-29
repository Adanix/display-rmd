<?php

namespace App\Policies;

use App\Models\PrayerSchedule;
use App\Models\User;

class PrayerSchedulePolicy
{
    public function view(User $user, PrayerSchedule $schedule): bool
    {
        return $user->hasPermission('prayer.view', $schedule->mosque_id)
            || $user->hasPermission('prayer.manage', $schedule->mosque_id);
    }

    public function manage(User $user, PrayerSchedule $schedule): bool
    {
        return $user->hasPermission('prayer.manage', $schedule->mosque_id);
    }

    public function override(User $user, PrayerSchedule $schedule): bool
    {
        return $user->hasPermission('prayer.override', $schedule->mosque_id);
    }
}

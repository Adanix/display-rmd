<?php

namespace App\Policies;

use App\Models\TvDevice;
use App\Models\User;

class TvDevicePolicy
{
    public function view(User $user, TvDevice $device): bool
    {
        return $user->hasPermission('device.view', $device->mosque_id)
            || $user->hasPermission('device.manage', $device->mosque_id);
    }

    public function pair(User $user, string $mosqueId): bool
    {
        return $user->hasPermission('device.manage', $mosqueId)
            || $user->hasPermission('device.pair', $mosqueId);
    }

    public function manage(User $user, TvDevice $device): bool
    {
        return $user->hasPermission('device.manage', $device->mosque_id);
    }
}

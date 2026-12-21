<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('mosque.{mosqueId}.display', function (User $user, string $mosqueId): bool {
    return $user->is_active && $user->hasPermission('display.view', $mosqueId);
});

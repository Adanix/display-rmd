<?php

namespace App\Policies;

use App\Models\Mosque;
use App\Models\User;

class MosquePolicy
{
    public function view(User $user, Mosque $mosque): bool
    {
        return $user->hasPermission('mosque.view', $mosque->id)
            || $user->hasPermission('mosque.manage', $mosque->id);
    }

    public function update(User $user, Mosque $mosque): bool
    {
        return $user->hasPermission('mosque.manage', $mosque->id);
    }

    public function updateSecurity(User $user, Mosque $mosque): bool
    {
        return $user->hasPermission('mosque.manage_security', $mosque->id)
            || $user->hasPermission('system.manage', $mosque->id);
    }
}

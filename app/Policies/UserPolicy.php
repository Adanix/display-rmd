<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function manageAny(User $actor, string $mosqueId): bool
    {
        return $actor->hasPermission('user.manage', $mosqueId);
    }

    public function manage(User $actor, User $target, string $mosqueId): bool
    {
        if (! $actor->hasPermission('user.manage', $mosqueId)) {
            return false;
        }

        if (! $target->mosques()->where('mosques.id', $mosqueId)->exists()) {
            return false;
        }

        if ($target->isSuperAdmin($mosqueId) && ! $actor->isSuperAdmin($mosqueId)) {
            return false;
        }

        return true;
    }
}

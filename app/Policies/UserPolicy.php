<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function manage(User $actor, string $mosqueId): bool
    {
        return $actor->hasPermission('user.manage', $mosqueId);
    }
}

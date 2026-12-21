<?php

namespace App\Policies;

use App\Models\ContentItem;
use App\Models\User;

class ContentItemPolicy
{
    public function view(User $user, ContentItem $item): bool
    {
        return $user->hasPermission('content.view', $item->mosque_id);
    }

    public function update(User $user, ContentItem $item): bool
    {
        return $user->hasPermission('content.manage', $item->mosque_id)
            || ($user->hasPermission('content.draft', $item->mosque_id) && $item->created_by === $user->id);
    }

    public function publish(User $user, ContentItem $item): bool
    {
        return $user->hasPermission('content.manage', $item->mosque_id);
    }

    public function delete(User $user, ContentItem $item): bool
    {
        return $user->hasPermission('content.manage', $item->mosque_id);
    }
}

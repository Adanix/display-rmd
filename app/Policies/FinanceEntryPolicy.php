<?php

namespace App\Policies;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Models\FinanceEntry;
use App\Models\User;

class FinanceEntryPolicy
{
    public function view(User $user, FinanceEntry $entry): bool
    {
        return $user->hasPermission('finance.manage', $entry->mosque_id);
    }

    public function update(User $user, FinanceEntry $entry): bool
    {
        return $entry->status === FinanceEntryStatus::Draft
            && $user->hasPermission('finance.manage', $entry->mosque_id);
    }

    public function delete(User $user, FinanceEntry $entry): bool
    {
        return $entry->status === FinanceEntryStatus::Draft
            && $user->hasPermission('finance.manage', $entry->mosque_id);
    }

    public function post(User $user, FinanceEntry $entry): bool
    {
        return $entry->status === FinanceEntryStatus::Draft
            && $user->hasPermission('finance.post', $entry->mosque_id);
    }

    public function reverse(User $user, FinanceEntry $entry): bool
    {
        return $entry->status === FinanceEntryStatus::Posted
            && $entry->entry_type !== FinanceEntryType::Reversal
            && $user->hasPermission('finance.post', $entry->mosque_id);
    }
}

<?php

namespace App\Policies;

use App\Models\DonationInstruction;
use App\Models\User;

class DonationInstructionPolicy
{
    public function view(User $user, DonationInstruction $instruction): bool
    {
        return $user->hasPermission('donation.manage', $instruction->mosque_id)
            || $user->hasPermission('donation.approve', $instruction->mosque_id)
            || $user->hasPermission('finance.view_aggregate', $instruction->mosque_id);
    }

    public function update(User $user, DonationInstruction $instruction): bool
    {
        return $user->hasPermission('donation.manage', $instruction->mosque_id);
    }

    public function approve(User $user, DonationInstruction $instruction): bool
    {
        return $user->hasPermission('donation.approve', $instruction->mosque_id);
    }
}

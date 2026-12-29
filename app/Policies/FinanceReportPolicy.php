<?php

namespace App\Policies;

use App\Models\FinanceReport;
use App\Models\User;

class FinanceReportPolicy
{
    public function view(User $user, FinanceReport $report): bool
    {
        return $user->hasPermission('finance.report', $report->mosque_id)
            || ($report->status === 'published' && $user->hasPermission('finance.view_aggregate', $report->mosque_id));
    }

    public function approve(User $user, FinanceReport $report): bool
    {
        return $report->status !== 'published'
            && $user->hasPermission('finance.report', $report->mosque_id);
    }

    public function delete(User $user, FinanceReport $report): bool
    {
        return $report->status !== 'published'
            && $user->hasPermission('finance.report', $report->mosque_id);
    }
}

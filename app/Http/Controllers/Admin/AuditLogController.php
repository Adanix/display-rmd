<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Mosque;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $actionFilter = Str::limit(trim((string) $request->query('action', '')), 100, '');
        $escapedFilter = addcslashes($actionFilter, '%_\\');

        $query = AuditLog::query()
            ->forMosque($mosque->id)
            ->with(['actorUser', 'actorDevice'])
            ->when($actionFilter !== '', fn ($q) => $q->where('action', 'like', "%{$escapedFilter}%"));

        // Scope audit visibility strictly by effective permissions rather than single-role branches
        if (! $user->isSuperAdmin($mosque->id)) {
            $canFinance = $user->hasPermission('finance.manage', $mosque->id)
                || $user->hasPermission('finance.report', $mosque->id)
                || $user->hasPermission('finance.view_aggregate', $mosque->id);
            $canUsers = $user->hasPermission('user.manage', $mosque->id);
            $canOperational = $user->hasPermission('display.manage', $mosque->id)
                || $user->hasPermission('content.manage', $mosque->id)
                || $user->hasPermission('prayer.manage', $mosque->id);

            if (! $canOperational && $canFinance) {
                $query->where(function ($sub) use ($user): void {
                    $sub->where('action', 'like', 'finance.%')
                        ->orWhere('action', 'like', 'donation.%')
                        ->orWhere('actor_user_id', $user->id);
                });
            } elseif (! $canOperational && ! $canFinance) {
                $query->where('actor_user_id', $user->id);
            } else {
                if (! $canUsers) {
                    $query->where('action', 'not like', 'auth.%')
                        ->where('action', 'not like', 'user.%');
                }
                if (! $canFinance) {
                    $query->where('action', 'not like', 'finance.%')
                        ->where('action', 'not like', 'donation.%');
                }
            }
        }

        $logs = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        return view('admin.audit-logs.index', ['logs' => $logs]);
    }
}

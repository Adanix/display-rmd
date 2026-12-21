<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Mosque;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $actionFilter = trim((string) $request->query('action', ''));

        $query = AuditLog::query()
            ->forMosque($mosque->id)
            ->with(['actorUser', 'actorDevice'])
            ->when($actionFilter !== '', fn ($q) => $q->where('action', 'like', "%{$actionFilter}%"));

        // Scope audit visibility per PRD Section 2.5
        if (! $user->isSuperAdmin($mosque->id)) {
            if ($user->hasRole('treasurer', $mosque->id)) {
                $query->where(function ($sub) use ($user): void {
                    $sub->where('action', 'like', 'finance.%')
                        ->orWhere('action', 'like', 'donation.%')
                        ->orWhere('actor_user_id', $user->id);
                });
            } elseif ($user->hasRole('content_editor', $mosque->id)) {
                $query->where('actor_user_id', $user->id);
            } else {
                $query->where('action', 'not like', 'auth.%')
                    ->where('action', 'not like', 'user.%');
            }
        }

        $logs = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        return view('admin.audit-logs.index', ['logs' => $logs]);
    }
}

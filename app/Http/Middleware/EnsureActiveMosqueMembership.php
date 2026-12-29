<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveMosqueMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($request->hasSession()) {
            $nowTs = now()->timestamp;
            $idleLimit = max(0, (int) config('masjid.security.idle_timeout_minutes', 0)) * 60;
            $absoluteLimit = max(0, (int) config('masjid.security.absolute_session_hours', 0)) * 3600;

            $loginAt = $request->session()->get('auth_login_at');
            if ($loginAt === null) {
                $loginAt = $nowTs;
                $request->session()->put('auth_login_at', $loginAt);
            } else {
                $loginAt = (int) $loginAt;
            }
            $lastActivity = (int) $request->session()->get('auth_last_activity', $nowTs);

            $idleExpired = $idleLimit > 0 && ($nowTs - $lastActivity) > $idleLimit;
            $absoluteExpired = $absoluteLimit > 0 && ($nowTs - $loginAt) > $absoluteLimit;

            if ($idleExpired || $absoluteExpired) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('status', __('masjid.messages.session_expired'));
            }

            $request->session()->put('auth_last_activity', $nowTs);
        }

        $mosque = $user->activeMosque();

        if ($mosque === null) {
            abort(403, __('masjid.messages.permission_denied'));
        }

        $request->attributes->set('currentMosque', $mosque);
        View::share('currentMosque', $mosque);

        return $next($request);
    }
}

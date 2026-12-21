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
            $idleLimit = ((int) config('masjid.security.idle_timeout_minutes', 30)) * 60;
            $absoluteLimit = ((int) config('masjid.security.absolute_session_hours', 12)) * 3600;

            $loginAt = (int) $request->session()->get('auth_login_at', $nowTs);
            $lastActivity = (int) $request->session()->get('auth_last_activity', $nowTs);

            if (($nowTs - $lastActivity) > $idleLimit || ($nowTs - $loginAt) > $absoluteLimit) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('status', __('masjid.messages.session_expiring'));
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

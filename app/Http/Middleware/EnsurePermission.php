<?php

namespace App\Http\Middleware;

use App\Models\Mosque;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        /** @var Mosque|null $mosque */
        $mosque = $request->attributes->get('currentMosque');

        if ($user === null || $mosque === null) {
            abort(403, __('masjid.messages.permission_denied'));
        }

        $allowed = false;
        foreach (explode('|', $permission) as $candidate) {
            $slug = trim($candidate);
            if ($slug !== '' && $user->hasPermission($slug, $mosque->id)) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed) {
            abort(403, __('masjid.messages.permission_denied'));
        }

        return $next($request);
    }
}

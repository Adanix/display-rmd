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

        if ($user === null || $mosque === null || ! $user->hasPermission($permission, $mosque->id)) {
            abort(403, __('masjid.messages.permission_denied'));
        }

        return $next($request);
    }
}

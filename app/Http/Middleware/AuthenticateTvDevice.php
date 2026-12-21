<?php

namespace App\Http\Middleware;

use App\Models\TvDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateTvDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $rawToken = $request->bearerToken();

        if (! is_string($rawToken) || $rawToken === '') {
            $cookieName = (string) config('masjid.security.tv_cookie_name', 'mdis_tv_device_token');
            $cookieVal = $request->cookie($cookieName);
            $rawToken = is_string($cookieVal) ? $cookieVal : null;
        }

        if ($rawToken === null || $rawToken === '') {
            return $this->unauthenticatedResponse($request);
        }

        $tokenHash = hash('sha256', $rawToken);

        $device = TvDevice::query()
            ->with('mosque')
            ->where('token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->first();

        if ($device === null || $device->isRevoked() || $device->mosque === null || ! $device->mosque->is_active) {
            return $this->unauthenticatedResponse($request);
        }

        $request->attributes->set('tvDevice', $device);
        $request->attributes->set('currentMosque', $device->mosque);

        return $next($request);
    }

    private function unauthenticatedResponse(Request $request): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => 'TV device authentication required or credential revoked.',
                'code' => 'device_unauthenticated',
            ], 401);
        }

        return redirect()->route('tv.pair');
    }
}

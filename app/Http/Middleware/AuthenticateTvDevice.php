<?php

namespace App\Http\Middleware;

use App\Models\TvDevice;
use Closure;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthenticateTvDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $cookieName = (string) config('masjid.security.tv_cookie_name', 'mdis_tv_device_token');
        $rawToken = $request->bearerToken();
        $fromCookie = false;

        if (! is_string($rawToken) || $rawToken === '') {
            $cookieVal = $request->cookie($cookieName);
            $rawToken = is_string($cookieVal) ? $cookieVal : null;
            $fromCookie = $rawToken !== null;
        }

        if ($rawToken === null || $rawToken === '') {
            return $this->unauthenticatedResponse($request);
        }

        $device = $this->resolveDeviceByToken($rawToken);

        // Legacy compatibility: support previously issued Laravel-encrypted cookies on API routes
        if ($device === null && $fromCookie) {
            $decrypted = $this->tryDecryptLegacyCookie($cookieName, $rawToken);
            if ($decrypted !== null) {
                $device = $this->resolveDeviceByToken($decrypted);
            }
        }

        if ($device === null || $device->isRevoked() || $device->mosque === null || ! $device->mosque->is_active) {
            return $this->unauthenticatedResponse($request);
        }

        $request->attributes->set('tvDevice', $device);
        $request->attributes->set('currentMosque', $device->mosque);

        return $next($request);
    }

    private function resolveDeviceByToken(string $rawToken): ?TvDevice
    {
        $tokenHash = hash('sha256', $rawToken);

        return TvDevice::query()
            ->with('mosque')
            ->where('token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->first();
    }

    private function tryDecryptLegacyCookie(string $cookieName, string $cookieValue): ?string
    {
        try {
            $decrypted = Crypt::decryptString($cookieValue);
            $key = (string) config('app.key');
            if (str_starts_with($key, 'base64:')) {
                $key = base64_decode(substr($key, 7), true) ?: $key;
            }
            $validated = CookieValuePrefix::validate($cookieName, $decrypted, [$key]);

            return is_string($validated) && $validated !== '' ? $validated : null;
        } catch (Throwable) {
            return null;
        }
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

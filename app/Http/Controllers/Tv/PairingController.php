<?php

namespace App\Http\Controllers\Tv;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tv\PairTvDeviceRequest;
use App\Services\Tv\TvDeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PairingController extends Controller
{
    public function __construct(private readonly TvDeviceService $deviceService) {}

    public function show(): View
    {
        return view('tv.pair');
    }

    public function store(PairTvDeviceRequest $request): RedirectResponse|JsonResponse
    {
        try {
            $result = $this->deviceService->consumePairingCode(
                rawCode: (string) $request->validated('pairing_code'),
                deviceName: $request->validated('device_name'),
                appVersion: $request->validated('app_version'),
                browserClass: Str::limit((string) ($request->validated('browser_class') ?: $request->userAgent()), 120, ''),
                resolution: $request->validated('resolution'),
            );
        } catch (HttpExceptionInterface $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
            }

            return back()->withErrors(['pairing_code' => $e->getMessage()]);
        }

        $cookieName = (string) config('masjid.security.tv_cookie_name', 'mdis_tv_device_token');
        $cookie = Cookie::make(
            name: $cookieName,
            value: $result['raw_token'],
            minutes: 60 * 24 * 365,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );

        if ($request->expectsJson()) {
            return response()->json([
                'device_id' => $result['device']->id,
                'device_name' => $result['device']->name,
                'device_token' => $result['raw_token'],
                'paired_at' => $result['device']->paired_at?->utc()->toIso8601String(),
            ], 201)->withCookie($cookie);
        }

        return redirect()->route('tv.player')->withCookie($cookie);
    }
}

<?php

namespace App\Http\Controllers\Tv;

use App\Http\Controllers\Controller;
use App\Models\Mosque;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicDisplayController extends Controller
{
    public function __construct(private readonly DisplaySnapshotService $snapshotService) {}

    public function show(): View
    {
        $mosque = $this->activeMosque();

        if ($mosque === null) {
            return view('tv.unconfigured');
        }

        $initialPayload = $this->snapshotService->applyDebugSlides(
            $mosque,
            $this->snapshotService->currentLivePayload($mosque),
        );

        return view('tv.player', [
            'device' => null,
            'mosque' => $mosque,
            'initialSnapshot' => $initialPayload,
            'isPreview' => false,
            'displayMode' => 'public',
            'debugSlides' => $this->snapshotService->debugSlidesEnabled(),
        ]);
    }

    public function version(): JsonResponse
    {
        $mosque = $this->activeMosque();

        if ($mosque === null) {
            return response()->json(['configured' => false], 404, [
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        $meta = $this->snapshotService->currentVersionMeta($mosque);

        return response()->json($meta, 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function snapshot(Request $request): JsonResponse
    {
        $mosque = $this->activeMosque();

        if ($mosque === null) {
            return response()->json(['message' => 'Profil masjid aktif belum dikonfigurasi.'], 404, [
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        $payload = $this->snapshotService->applyDebugSlides(
            $mosque,
            $this->snapshotService->currentLivePayload($mosque),
        );
        $debugEnabled = (bool) ($payload['debug']['enabled'] ?? false);
        $etagParts = [
            (string) ($payload['snapshot_version'] ?? ''),
            (string) ($payload['checksum'] ?? ''),
            (string) ($payload['prayer_schedule']['local_date'] ?? ''),
            (string) ($payload['prayer_schedule']['schedule_version'] ?? ''),
            (string) ($payload['prayer_schedule']['tomorrow_schedule_version'] ?? ''),
            (string) ($payload['calendar']['hijri_date'] ?? ''),
            (string) ($payload['calendar']['hijri_date_after_maghrib'] ?? ''),
            (string) ($payload['calendar']['hijri_rollover_policy'] ?? ''),
            (string) ($payload['calendar']['maghrib_at_utc'] ?? ''),
            (string) ($payload['prayer_state']['state'] ?? ''),
            (string) ($payload['emergency_override']['id'] ?? ''),
            (string) ($payload['display_settings']['skip_nonce'] ?? 0),
            (string) ($payload['cash_widget']['updated_at'] ?? ''),
            (string) (int) floor(now()->timestamp / 3600),
            (string) (int) $debugEnabled,
        ];
        if ($debugEnabled) {
            $etagParts[] = hash('sha256', (string) json_encode($payload['playlist'] ?? []));
        }
        $etag = '"'.substr(hash('sha256', implode('|', $etagParts)), 0, 24).'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response()->json(null, 304, [
                'ETag' => $etag,
                'Cache-Control' => 'no-cache, must-revalidate',
            ]);
        }

        return response()->json($payload, 200, [
            'ETag' => $etag,
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private function activeMosque(): ?Mosque
    {
        return Mosque::query()->where('is_active', true)->orderBy('created_at')->first();
    }
}

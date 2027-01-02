<?php

namespace App\Http\Controllers\Tv;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tv\TvAcknowledgementRequest;
use App\Http\Requests\Tv\TvHeartbeatRequest;
use App\Models\DisplaySnapshot;
use App\Models\Mosque;
use App\Models\TvDevice;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Tv\TvDeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class TvApiController extends Controller
{
    public function __construct(
        private readonly DisplaySnapshotService $snapshotService,
        private readonly TvDeviceService $deviceService,
        private readonly AuditLogService $audit,
    ) {}

    public function bootstrap(Request $request): JsonResponse
    {
        /** @var TvDevice $device */
        $device = $request->attributes->get('tvDevice');
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $current = DisplaySnapshot::query()
            ->forMosque($mosque->id)
            ->where('is_current', true)
            ->first();

        if ($current === null) {
            $current = $this->snapshotService->publish($mosque);
        }

        return response()->json([
            'server_now' => now()->utc()->toIso8601String(),
            'schema_version' => (int) config('masjid.schema_version', 1),
            'min_supported_app_version' => (string) config('masjid.supported_min_tv_version', '1.0.0'),
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'status' => $device->computedStatus()->value,
                'paired_at' => $device->paired_at?->utc()->toIso8601String(),
            ],
            'active_snapshot' => [
                'id' => $current->id,
                'version' => $current->version,
                'snapshot_version' => $current->payload['snapshot_version'] ?? (string) $current->version,
                'checksum' => $current->checksum,
                'published_at' => $current->published_at?->utc()->toIso8601String(),
            ],
            'polling_interval_seconds' => (int) config('masjid.display.polling_interval_seconds', 30),
            'heartbeat_interval_seconds' => (int) config('masjid.display.heartbeat_interval_seconds', 60),
        ])->withHeaders([
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function version(Request $request): JsonResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $meta = $this->snapshotService->currentVersionMeta($mosque);

        return response()->json($meta, 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function snapshot(Request $request): JsonResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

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
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->json($payload, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'ETag' => $etag,
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function heartbeat(TvHeartbeatRequest $request): JsonResponse
    {
        /** @var TvDevice $device */
        $device = $request->attributes->get('tvDevice');

        $updated = $this->deviceService->recordHeartbeat($device, $request->validated());

        return response()->json([
            'acknowledged_at' => now()->utc()->toIso8601String(),
            'device_status' => $updated->computedStatus()->value,
            'server_now' => now()->utc()->toIso8601String(),
        ]);
    }

    public function acknowledge(TvAcknowledgementRequest $request): JsonResponse
    {
        /** @var TvDevice $device */
        $device = $request->attributes->get('tvDevice');

        $data = $request->validated();
        $ackId = Str::ulid()->toBase32();

        if ($data['event_type'] === 'snapshot_activated' && isset($data['snapshot_version'])) {
            $device->update([
                'last_snapshot_version' => $data['snapshot_version'],
                'last_error_code' => null,
                'last_error_message' => null,
                'last_seen_at' => now()->utc(),
            ]);
        } elseif (in_array($data['event_type'], ['asset_failed', 'audio_unavailable'], true)) {
            $device->update([
                'last_error_code' => $data['event_type'],
                'last_error_message' => $data['detail'] ?? null,
                'last_seen_at' => now()->utc(),
            ]);
        }

        $this->audit->record(
            action: 'tv.ack.'.$data['event_type'],
            mosqueId: $device->mosque_id,
            actorDevice: $device,
            target: $device,
            after: [
                'ack_id' => $ackId,
                'snapshot_version' => $data['snapshot_version'] ?? null,
                'state_event_key' => $data['state_event_key'] ?? null,
                'detail' => $data['detail'] ?? null,
            ],
            request: $request,
        );

        return response()->json([
            'acknowledgement_id' => $ackId,
            'server_now' => now()->utc()->toIso8601String(),
        ], 202);
    }

    public function unpair(Request $request): JsonResponse
    {
        /** @var TvDevice $device */
        $device = $request->attributes->get('tvDevice');

        $this->deviceService->revokeDevice($device);

        $cookieName = (string) config('masjid.security.tv_cookie_name', 'mdis_tv_device_token');

        return response()->json([
            'status' => 'revoked',
            'redirect_url' => route('tv.pair'),
        ])->withCookie(Cookie::forget($cookieName));
    }
}

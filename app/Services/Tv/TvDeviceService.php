<?php

namespace App\Services\Tv;

use App\Enums\DeviceStatus;
use App\Models\Mosque;
use App\Models\TvDevice;
use App\Models\TvPairingCode;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class TvDeviceService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * @return array{code: string, record: TvPairingCode}
     */
    public function generatePairingCode(Mosque $mosque, ?string $deviceName, User $actor): array
    {
        $ttlMinutes = (int) config('masjid.display.pairing_code_ttl_minutes', 5);
        $rawCode = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $hash = hash('sha256', $rawCode);

        $record = TvPairingCode::query()->create([
            'mosque_id' => $mosque->id,
            'device_name' => $deviceName !== null && trim($deviceName) !== '' ? trim($deviceName) : null,
            'code_hash' => $hash,
            'expires_at' => now()->utc()->addMinutes($ttlMinutes),
            'created_by' => $actor->id,
        ]);

        $this->audit->record(
            action: 'tv.pairing_code_created',
            mosqueId: $mosque->id,
            actorUser: $actor,
            target: $record,
            after: [
                'device_name' => $record->device_name,
                'expires_at' => $record->expires_at->toIso8601String(),
            ],
        );

        return ['code' => $rawCode, 'record' => $record];
    }

    /**
     * @return array{device: TvDevice, raw_token: string}
     */
    public function consumePairingCode(
        string $rawCode,
        ?string $deviceName = null,
        ?string $appVersion = null,
        ?string $browserClass = null,
        ?string $resolution = null,
    ): array {
        $normalized = preg_replace('/\D+/', '', $rawCode) ?? '';

        if (strlen($normalized) !== 8) {
            throw new InvalidArgumentException('Kode pemasangan harus terdiri dari tepat 8 angka.');
        }

        $codeHash = hash('sha256', $normalized);

        return DB::transaction(function () use ($codeHash, $deviceName, $appVersion, $browserClass, $resolution): array {
            /** @var TvPairingCode|null $pairing */
            $pairing = TvPairingCode::query()
                ->where('code_hash', $codeHash)
                ->lockForUpdate()
                ->first();

            if ($pairing === null || $pairing->used_at !== null || $pairing->expires_at->isPast()) {
                throw new UnprocessableEntityHttpException('Kode pemasangan tidak valid, sudah digunakan, atau telah kedaluwarsa.');
            }

            $pairing->used_at = now()->utc();
            $pairing->save();

            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            $resolvedName = $deviceName !== null && trim($deviceName) !== ''
                ? trim($deviceName)
                : ($pairing->device_name ?: 'Layar TV Masjid');

            $device = TvDevice::query()->create([
                'mosque_id' => $pairing->mosque_id,
                'name' => $resolvedName,
                'token_hash' => $tokenHash,
                'status' => DeviceStatus::Online,
                'app_version' => $appVersion ?: (string) config('masjid.app_version', '1.0.0'),
                'browser_class' => $browserClass,
                'resolution' => $resolution,
                'paired_at' => now()->utc(),
                'last_seen_at' => now()->utc(),
            ]);

            $this->audit->record(
                action: 'tv.device_paired',
                mosqueId: $device->mosque_id,
                actorDevice: $device,
                target: $device,
                after: [
                    'device_name' => $device->name,
                    'app_version' => $device->app_version,
                    'resolution' => $device->resolution,
                ],
            );

            return ['device' => $device, 'raw_token' => $rawToken];
        });
    }

    /**
     * @param  array<string, mixed>  $telemetry
     */
    public function recordHeartbeat(TvDevice $device, array $telemetry): TvDevice
    {
        $driftLimitMs = ((int) config('masjid.display.clock_drift_warning_seconds', 5)) * 1000;
        $clockOffsetMs = isset($telemetry['clock_offset_ms']) ? (int) $telemetry['clock_offset_ms'] : $device->clock_offset_ms;
        $errorCode = array_key_exists('last_error_code', $telemetry) ? $telemetry['last_error_code'] : null;

        $isDegraded = ($errorCode !== null && $errorCode !== '')
            || ($clockOffsetMs !== null && abs($clockOffsetMs) > $driftLimitMs);

        $device->update([
            'app_version' => $telemetry['app_version'] ?? $device->app_version,
            'browser_class' => $telemetry['browser_class'] ?? $device->browser_class,
            'resolution' => $telemetry['resolution'] ?? $device->resolution,
            'last_snapshot_version' => $telemetry['last_snapshot_version'] ?? $device->last_snapshot_version,
            'last_prayer_state' => $telemetry['current_prayer_state'] ?? $device->last_prayer_state,
            'clock_offset_ms' => $clockOffsetMs,
            'audio_unlocked' => array_key_exists('audio_unlocked', $telemetry)
                ? (bool) $telemetry['audio_unlocked']
                : $device->audio_unlocked,
            'cache_metrics' => $telemetry['cache_metrics'] ?? $device->cache_metrics,
            'last_error_code' => $errorCode,
            'last_error_message' => $telemetry['last_error_message'] ?? null,
            'last_seen_at' => now()->utc(),
            'status' => $isDegraded ? DeviceStatus::Degraded : DeviceStatus::Online,
        ]);

        return $device->fresh();
    }

    public function revokeDevice(TvDevice $device, ?User $actor = null): TvDevice
    {
        $device->update([
            'status' => DeviceStatus::Revoked,
            'revoked_at' => now()->utc(),
            'revoked_by' => $actor?->id,
        ]);

        $this->audit->record(
            action: 'tv.device_revoked',
            mosqueId: $device->mosque_id,
            actorUser: $actor,
            actorDevice: $actor === null ? $device : null,
            target: $device,
            after: ['status' => DeviceStatus::Revoked->value],
        );

        return $device->fresh();
    }

    public function rotateToken(TvDevice $device, User $actor): string
    {
        $rawToken = bin2hex(random_bytes(32));

        $device->update([
            'token_hash' => hash('sha256', $rawToken),
            'revoked_at' => null,
            'revoked_by' => null,
            'status' => DeviceStatus::PairingPending,
        ]);

        $this->audit->record(
            action: 'tv.device_token_rotated',
            mosqueId: $device->mosque_id,
            actorUser: $actor,
            target: $device,
            after: ['rotated' => true],
        );

        return $rawToken;
    }
}

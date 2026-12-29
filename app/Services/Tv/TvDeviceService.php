<?php

namespace App\Services\Tv;

use App\Enums\DeviceStatus;
use App\Models\Mosque;
use App\Models\TvDevice;
use App\Models\TvPairingCode;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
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
        $rawCode = '';
        $record = null;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $rawCode = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            $hash = $this->hashPairingCode($rawCode);

            try {
                $record = TvPairingCode::query()->create([
                    'mosque_id' => $mosque->id,
                    'device_name' => $deviceName !== null && trim($deviceName) !== '' ? Str::limit(trim($deviceName), 120, '') : null,
                    'code_hash' => $hash,
                    'expires_at' => now()->utc()->addMinutes($ttlMinutes),
                    'created_by' => $actor->id,
                ]);
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt === 4) {
                    throw $e;
                }
            }
        }

        /** @var TvPairingCode $record */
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

        $hmacHash = $this->hashPairingCode($normalized);
        $legacyHash = hash('sha256', $normalized);

        return DB::transaction(function () use ($hmacHash, $legacyHash, $deviceName, $appVersion, $browserClass, $resolution): array {
            /** @var TvPairingCode|null $pairing */
            $pairing = TvPairingCode::query()
                ->whereIn('code_hash', array_values(array_unique([$hmacHash, $legacyHash])))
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
                ? Str::limit(trim($deviceName), 120, '')
                : ($pairing->device_name ?: 'Layar TV Masjid');

            $cleanBrowserClass = $browserClass !== null && trim($browserClass) !== ''
                ? Str::limit(trim($browserClass), 120, '')
                : null;

            $device = TvDevice::query()->create([
                'mosque_id' => $pairing->mosque_id,
                'name' => $resolvedName,
                'token_hash' => $tokenHash,
                'status' => DeviceStatus::Online,
                'app_version' => Str::limit($appVersion ?: (string) config('masjid.app_version', '1.0.0'), 40, ''),
                'browser_class' => $cleanBrowserClass,
                'resolution' => $resolution !== null ? Str::limit(trim($resolution), 32, '') : null,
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

        $rawErrorCode = array_key_exists('last_error_code', $telemetry) ? $telemetry['last_error_code'] : null;
        $errorCode = is_string($rawErrorCode) && trim($rawErrorCode) !== ''
            ? Str::limit(trim($rawErrorCode), 80, '')
            : null;
        $rawErrorMessage = $telemetry['last_error_message'] ?? null;
        $errorMessage = is_string($rawErrorMessage) && trim($rawErrorMessage) !== ''
            ? Str::limit(trim($rawErrorMessage), 240, '')
            : null;

        $isDegraded = $errorCode !== null
            || ($clockOffsetMs !== null && abs($clockOffsetMs) > $driftLimitMs);

        $browserClass = isset($telemetry['browser_class']) && trim((string) $telemetry['browser_class']) !== ''
            ? Str::limit(trim((string) $telemetry['browser_class']), 120, '')
            : $device->browser_class;
        $snapshotVersion = isset($telemetry['last_snapshot_version']) && trim((string) $telemetry['last_snapshot_version']) !== ''
            ? Str::limit(trim((string) $telemetry['last_snapshot_version']), 64, '')
            : $device->last_snapshot_version;

        TvDevice::query()
            ->whereKey($device->id)
            ->whereNull('revoked_at')
            ->update([
                'app_version' => isset($telemetry['app_version']) ? Str::limit((string) $telemetry['app_version'], 40, '') : $device->app_version,
                'browser_class' => $browserClass,
                'resolution' => isset($telemetry['resolution']) ? Str::limit((string) $telemetry['resolution'], 32, '') : $device->resolution,
                'last_snapshot_version' => $snapshotVersion,
                'last_prayer_state' => $telemetry['current_prayer_state'] ?? $device->last_prayer_state,
                'clock_offset_ms' => $clockOffsetMs,
                'audio_unlocked' => array_key_exists('audio_unlocked', $telemetry)
                    ? (bool) $telemetry['audio_unlocked']
                    : $device->audio_unlocked,
                'cache_metrics' => array_key_exists('cache_metrics', $telemetry) ? $telemetry['cache_metrics'] : $device->cache_metrics,
                'last_error_code' => $errorCode,
                'last_error_message' => $errorMessage,
                'last_seen_at' => now()->utc(),
                'status' => ($isDegraded ? DeviceStatus::Degraded : DeviceStatus::Online)->value,
                'updated_at' => now(),
            ]);

        return $device->fresh() ?? $device;
    }

    public function revokeDevice(TvDevice $device, ?User $actor = null): TvDevice
    {
        if ($device->isRevoked()) {
            return $device;
        }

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
        if ($device->isRevoked()) {
            throw new ConflictHttpException('Perangkat TV yang sudah dicabut tidak dapat dirotasi tokennya. Lakukan pemasangan ulang.');
        }

        $rawToken = bin2hex(random_bytes(32));

        $device->update([
            'token_hash' => hash('sha256', $rawToken),
            'paired_at' => null,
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

    private function hashPairingCode(string $normalizedCode): string
    {
        $key = (string) config('app.key', 'mdis-pairing');

        return hash_hmac('sha256', $normalizedCode, $key);
    }
}

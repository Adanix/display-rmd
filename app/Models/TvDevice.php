<?php

namespace App\Models;

use App\Enums\DeviceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvDevice extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'name',
        'location_label',
        'token_hash',
        'status',
        'app_version',
        'browser_class',
        'resolution',
        'last_seen_at',
        'last_snapshot_version',
        'last_prayer_state',
        'clock_offset_ms',
        'audio_unlocked',
        'cache_metrics',
        'last_error_code',
        'last_error_message',
        'paired_at',
        'revoked_at',
        'revoked_by',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'status' => DeviceStatus::class,
            'last_seen_at' => 'datetime',
            'paired_at' => 'datetime',
            'revoked_at' => 'datetime',
            'clock_offset_ms' => 'integer',
            'audio_unlocked' => 'boolean',
            'cache_metrics' => 'array',
        ];
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function computedStatus(): DeviceStatus
    {
        if ($this->revoked_at !== null || $this->status === DeviceStatus::Revoked) {
            return DeviceStatus::Revoked;
        }

        if ($this->paired_at === null) {
            return DeviceStatus::PairingPending;
        }

        $threshold = (int) config('masjid.display.offline_threshold_seconds', 150);

        if ($this->last_seen_at === null || $this->last_seen_at->diffInSeconds(now()) > $threshold) {
            return DeviceStatus::Offline;
        }

        $driftLimitMs = ((int) config('masjid.display.clock_drift_warning_seconds', 5)) * 1000;

        if ($this->last_error_code !== null || ($this->clock_offset_ms !== null && abs($this->clock_offset_ms) > $driftLimitMs)) {
            return DeviceStatus::Degraded;
        }

        return DeviceStatus::Online;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null || $this->status === DeviceStatus::Revoked;
    }
}

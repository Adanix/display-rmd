<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationSyncLog extends Model
{
    use HasUlids;

    protected $fillable = [
        'mosque_id',
        'provider',
        'operation',
        'status',
        'http_status',
        'started_at',
        'completed_at',
        'duration_ms',
        'error_code',
        'redacted_metadata',
    ];

    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'duration_ms' => 'integer',
            'redacted_metadata' => 'array',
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
}

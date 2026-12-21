<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MediaAsset extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'mosque_id',
        'title',
        'kind',
        'storage_disk',
        'object_key',
        'derivative_tv_key',
        'derivative_thumb_key',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'duration_seconds',
        'checksum',
        'crop_mode',
        'status',
        'show_in_gallery',
        'uploaded_by',
        'approved_by',
        'processed_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_seconds' => 'integer',
            'show_in_gallery' => 'boolean',
            'processed_at' => 'datetime',
            'metadata' => 'array',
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

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(MediaAssetUsage::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }
}

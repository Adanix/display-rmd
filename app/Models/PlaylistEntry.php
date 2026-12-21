<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaylistEntry extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'content_item_id',
        'slide_type',
        'reference_id',
        'label',
        'position',
        'duration_seconds',
        'enabled',
        'active_from',
        'active_until',
        'schedule_rule',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_seconds' => 'integer',
            'enabled' => 'boolean',
            'active_from' => 'datetime',
            'active_until' => 'datetime',
            'schedule_rule' => 'array',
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

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }
}

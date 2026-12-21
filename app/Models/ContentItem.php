<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContentItem extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'mosque_id',
        'type',
        'title',
        'body',
        'language',
        'status',
        'starts_at',
        'ends_at',
        'publish_at',
        'unpublish_at',
        'priority',
        'created_by',
        'published_by',
        'published_at',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'type' => ContentType::class,
            'status' => ContentStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'publish_at' => 'datetime',
            'unpublish_at' => 'datetime',
            'published_at' => 'datetime',
            'priority' => 'integer',
            'settings' => 'array',
        ];
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function scopeEligibleAt(Builder $query, CarbonInterface $at): Builder
    {
        return $query
            ->where('status', ContentStatus::Published->value)
            ->where(function (Builder $q) use ($at): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at);
            })
            ->where(function (Builder $q) use ($at): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $at);
            })
            ->where(function (Builder $q) use ($at): void {
                $q->whereNull('unpublish_at')->orWhere('unpublish_at', '>', $at);
            });
    }

    public function isEligibleAt(CarbonInterface $at): bool
    {
        if ($this->status !== ContentStatus::Published) {
            return false;
        }

        if ($this->starts_at !== null && $this->starts_at->gt($at)) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->lte($at)) {
            return false;
        }

        if ($this->unpublish_at !== null && $this->unpublish_at->lte($at)) {
            return false;
        }

        return true;
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public function event(): HasOne
    {
        return $this->hasOne(Event::class);
    }

    public function announcement(): HasOne
    {
        return $this->hasOne(Announcement::class);
    }

    public function educationItem(): HasOne
    {
        return $this->hasOne(EducationItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}

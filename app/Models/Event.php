<?php

namespace App\Models;

use App\Enums\EventAudience;
use App\Enums\EventCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'content_item_id',
        'slug',
        'category',
        'speaker_name',
        'theme',
        'book_title',
        'audience',
        'starts_at',
        'ends_at',
        'venue',
        'poster_media_id',
    ];

    protected function casts(): array
    {
        return [
            'category' => EventCategory::class,
            'audience' => EventAudience::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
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

    public function poster(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'poster_media_id');
    }
}

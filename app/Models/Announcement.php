<?php

namespace App\Models;

use App\Enums\AnnouncementCategory;
use App\Enums\NoticeSeverity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'content_item_id',
        'category',
        'severity',
        'show_on_reconnect',
        'extension_reason',
        'poster_media_id',
        'public_contact_confirmed',
        'public_contact_info',
    ];

    protected function casts(): array
    {
        return [
            'category' => AnnouncementCategory::class,
            'severity' => NoticeSeverity::class,
            'show_on_reconnect' => 'boolean',
            'public_contact_confirmed' => 'boolean',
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

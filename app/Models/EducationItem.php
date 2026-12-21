<?php

namespace App\Models;

use App\Enums\EducationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EducationItem extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'content_item_id',
        'education_type',
        'arabic_text',
        'translation',
        'source_name',
        'reference',
        'grade',
        'context_note',
        'poster_media_id',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'education_type' => EducationType::class,
            'reviewed_at' => 'datetime',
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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'poster_media_id');
    }

    public function isReviewed(): bool
    {
        return $this->reviewed_by !== null && $this->reviewed_at !== null;
    }
}

<?php

namespace App\Models;

use App\Enums\QurbanCowStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QurbanCow extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'qurban_season_id',
        'public_reference',
        'status',
        'received_at',
        'participant_private_label',
        'public_name_consent',
        'attachment_media_id',
        'status_change_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => QurbanCowStatus::class,
            'received_at' => 'datetime',
            'public_name_consent' => 'boolean',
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

    public function season(): BelongsTo
    {
        return $this->belongsTo(QurbanSeason::class, 'qurban_season_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'attachment_media_id');
    }
}

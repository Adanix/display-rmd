<?php

namespace App\Models;

use App\Enums\QurbanCowStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QurbanSeason extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'hijri_year',
        'eid_adha_date',
        'countdown_enabled',
        'show_confirmed_count',
        'target_cows',
        'slaughter_starts_at',
        'distribution_starts_at',
        'venue',
        'distribution_venue',
        'distribution_info',
        'starts_at',
        'ends_at',
        'status',
        'date_override_reason',
        'overridden_by',
    ];

    protected function casts(): array
    {
        return [
            'hijri_year' => 'integer',
            'eid_adha_date' => 'date',
            'countdown_enabled' => 'boolean',
            'show_confirmed_count' => 'boolean',
            'target_cows' => 'integer',
            'slaughter_starts_at' => 'datetime',
            'distribution_starts_at' => 'datetime',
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

    public function cows(): HasMany
    {
        return $this->hasMany(QurbanCow::class);
    }

    /**
     * @return array{pledged: int, confirmed: int, received: int, cancelled: int}
     */
    public function cowCounts(): array
    {
        $grouped = $this->cows()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pledged' => (int) ($grouped[QurbanCowStatus::Pledged->value] ?? 0),
            'confirmed' => (int) ($grouped[QurbanCowStatus::Confirmed->value] ?? 0),
            'received' => (int) ($grouped[QurbanCowStatus::Received->value] ?? 0),
            'cancelled' => (int) ($grouped[QurbanCowStatus::Cancelled->value] ?? 0),
        ];
    }
}

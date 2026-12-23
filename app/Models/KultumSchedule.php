<?php

namespace App\Models;

use App\Enums\KultumSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KultumSchedule extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'slot',
        'schedule_date',
        'speaker_name',
        'topic',
        'notes',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'slot' => KultumSlot::class,
            'schedule_date' => 'date',
        ];
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function scopeForSlot(Builder $query, KultumSlot|string $slot): Builder
    {
        $value = $slot instanceof KultumSlot ? $slot->value : $slot;

        return $query->where('slot', $value);
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }
}

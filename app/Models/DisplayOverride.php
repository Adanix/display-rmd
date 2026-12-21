<?php

namespace App\Models;

use App\Enums\NoticeSeverity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisplayOverride extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'level',
        'category',
        'title',
        'body',
        'starts_at',
        'ends_at',
        'show_on_reconnect',
        'status',
        'created_by',
        'confirmed_by',
        'ended_by',
        'ended_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'level' => NoticeSeverity::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'show_on_reconnect' => 'boolean',
            'ended_at' => 'datetime',
        ];
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function scopeActiveAt(Builder $query, CarbonInterface $at): Builder
    {
        return $query
            ->where('status', 'active')
            ->whereNull('ended_at')
            ->where('starts_at', '<=', $at)
            ->where('ends_at', '>', $at);
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceAnnualSummary extends Model
{
    use HasFactory, HasUlids;

    /** @var array<int, string> */
    public const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    protected $fillable = [
        'mosque_id',
        'year',
        'month',
        'title',
        'total_income',
        'total_expense',
        'closing_balance',
        'notes',
        'show_on_tv',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'total_income' => 'decimal:2',
            'total_expense' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'show_on_tv' => 'boolean',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function monthName(): string
    {
        return self::MONTH_NAMES[(int) $this->month] ?? 'Januari';
    }

    public function periodLabel(): string
    {
        return $this->monthName().' '.$this->year;
    }

    public function displayLabel(): string
    {
        $custom = trim((string) ($this->title ?? ''));

        return $custom !== '' ? $custom : "Rekap Kas {$this->periodLabel()}";
    }
}

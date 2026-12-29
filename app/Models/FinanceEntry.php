<?php

namespace App\Models;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class FinanceEntry extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'fund_account_id',
        'entry_type',
        'amount',
        'currency',
        'occurred_at',
        'reference',
        'description',
        'counterparty_label',
        'public_donor_consent',
        'attachment_media_id',
        'status',
        'created_by',
        'posted_by',
        'posted_at',
        'reversal_of_id',
        'reversal_reason',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'entry_type' => FinanceEntryType::class,
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'public_donor_consent' => 'boolean',
            'status' => FinanceEntryStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $entry): void {
            $originalStatus = $entry->getRawOriginal('status');

            if ($originalStatus === FinanceEntryStatus::Posted->value) {
                $dirtyKeys = array_keys($entry->getDirty());
                $disallowedKeys = array_diff($dirtyKeys, ['status', 'updated_at']);
                $allowedReversalTransition = $disallowedKeys === [] && in_array('status', $dirtyKeys, true);

                if (! $allowedReversalTransition || $entry->status !== FinanceEntryStatus::Reversed) {
                    throw new LogicException(__('masjid.messages.finance_locked'));
                }
            }

            if ($originalStatus === FinanceEntryStatus::Reversed->value) {
                throw new LogicException(__('masjid.messages.finance_locked'));
            }
        });

        static::deleting(function (self $entry): void {
            if ($entry->getRawOriginal('status') !== FinanceEntryStatus::Draft->value) {
                throw new LogicException(__('masjid.messages.finance_locked'));
            }
        });
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public function fundAccount(): BelongsTo
    {
        return $this->belongsTo(FundAccount::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'attachment_media_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversalEntry(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }
}

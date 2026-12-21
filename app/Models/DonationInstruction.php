<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DonationInstruction extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'mosque_id',
        'fund_account_id',
        'recipient_name',
        'bank_name',
        'account_number_encrypted',
        'account_holder',
        'qris_media_id',
        'purpose',
        'instruction_text',
        'is_pinned_qris',
        'status',
        'verified_by',
        'verified_at',
        'approved_by',
        'approved_at',
        'starts_at',
        'ends_at',
    ];

    protected $hidden = [
        'account_number_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'is_pinned_qris' => 'boolean',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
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

    public function fundAccount(): BelongsTo
    {
        return $this->belongsTo(FundAccount::class);
    }

    public function qrisMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'qris_media_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isPubliclyApproved(): bool
    {
        return $this->status === 'published'
            && $this->verified_by !== null
            && $this->verified_at !== null
            && $this->approved_by !== null
            && $this->approved_at !== null;
    }

    public function maskedAccountNumber(): ?string
    {
        $number = $this->account_number_encrypted;

        if (! is_string($number) || $number === '') {
            return null;
        }

        $len = strlen($number);

        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4).substr($number, -4);
    }
}

<?php

namespace App\Models;

use App\Enums\SerambiBookingCategory;
use App\Enums\SerambiBookingStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SerambiBooking extends Model
{
    use HasFactory, HasUlids;

    /** @var list<string> */
    public const DEFAULT_AREAS = [
        'Serambi Masjid',
        'Serambi Utama',
        'Serambi Utara',
        'Serambi Selatan',
        'Serambi Timur',
        'Ruang Rapat Takmir',
    ];

    protected $fillable = [
        'mosque_id',
        'booking_code',
        'event_name',
        'category',
        'organizer_name',
        'contact_name',
        'contact_phone',
        'area_name',
        'booking_date',
        'display_from_date',
        'starts_at',
        'ends_at',
        'estimated_participants',
        'notes',
        'status',
        'show_on_tv',
        'submitted_via',
        'submitted_ip',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'category' => SerambiBookingCategory::class,
            'status' => SerambiBookingStatus::class,
            'booking_date' => 'date',
            'display_from_date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'estimated_participants' => 'integer',
            'show_on_tv' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function scopeForMosque(Builder $query, string $mosqueId): Builder
    {
        return $query->where('mosque_id', $mosqueId);
    }

    public function scopeEligibleForTvAt(Builder $query, CarbonInterface $nowUtc, string $localTodayDate): Builder
    {
        return $query
            ->where('status', SerambiBookingStatus::Approved->value)
            ->where('show_on_tv', true)
            ->whereDate('display_from_date', '<=', $localTodayDate)
            ->where('ends_at', '>', $nowUtc);
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public static function normalizeAreaName(string $areaName): string
    {
        $stripped = trim(strip_tags($areaName));

        return (string) (preg_replace('/\s+/u', ' ', $stripped) ?? $stripped);
    }

    public static function generateBookingCode(CarbonInterface $date): string
    {
        $prefix = 'SRB-'.$date->format('ymd').'-';

        do {
            $code = $prefix.strtoupper(Str::random(6));
        } while (self::query()->where('booking_code', $code)->exists());

        return $code;
    }

    public static function findConflictingBooking(
        string $mosqueId,
        string $bookingDate,
        string $areaName,
        CarbonInterface $startsAtUtc,
        CarbonInterface $endsAtUtc,
        ?string $ignoreId = null,
    ): ?self {
        $normalizedArea = mb_strtolower(self::normalizeAreaName($areaName));

        return self::query()
            ->forMosque($mosqueId)
            ->where('status', SerambiBookingStatus::Approved->value)
            ->whereRaw('LOWER(TRIM(area_name)) = ?', [$normalizedArea])
            ->where('starts_at', '<', $endsAtUtc)
            ->where('ends_at', '>', $startsAtUtc)
            ->when($ignoreId !== null, fn (Builder $q): Builder => $q->where('id', '!=', $ignoreId))
            ->orderBy('starts_at')
            ->first();
    }
}

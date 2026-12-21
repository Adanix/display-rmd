<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisplaySetting extends Model
{
    use HasFactory, HasUlids;

    /** @var list<string> */
    public const SLIDE_TYPES = [
        'event',
        'announcement',
        'lelayu',
        'education',
        'friday_schedule',
        'finance_summary',
        'donation_instruction',
        'ramadan_activity',
        'ramadan_finance',
        'qurban',
        'phbi_countdown',
        'gallery',
    ];

    protected $fillable = [
        'mosque_id',
        'settings',
        'version',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'version' => 'integer',
        ];
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    /**
     * @return array<string, bool>
     */
    public static function defaultSlideTypes(): array
    {
        $map = [];
        foreach (self::SLIDE_TYPES as $type) {
            $map[$type] = true;
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultSettings(): array
    {
        return [
            'show_header_contact' => false,
            'show_ticker' => true,
            'ticker_speed_px_per_sec' => 28,
            'ticker_pause_seconds' => 2,
            'ticker_static_mode' => false,
            'ticker_static_interval_seconds' => 12,
            'default_slide_duration_seconds' => 25,
            'qris_pin_enabled' => false,
            'playlist_paused' => false,
            'playlist_shuffle' => false,
            'pinned_slide_id' => null,
            'skip_nonce' => 0,
            'friday_show_next_week' => false,
            'display_language' => 'id',
            'hide_cursor_kiosk' => true,
            'enabled_slide_types' => self::defaultSlideTypes(),
            'disabled_slide_keys' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function normalizeSettings(array $raw): array
    {
        $merged = array_merge(self::defaultSettings(), $raw);

        $rawTypes = is_array($raw['enabled_slide_types'] ?? null) ? $raw['enabled_slide_types'] : [];
        $normalizedTypes = [];
        foreach (self::SLIDE_TYPES as $type) {
            $normalizedTypes[$type] = array_key_exists($type, $rawTypes)
                ? (bool) $rawTypes[$type]
                : true;
        }
        $merged['enabled_slide_types'] = $normalizedTypes;

        $rawDisabled = is_array($raw['disabled_slide_keys'] ?? null) ? $raw['disabled_slide_keys'] : [];
        $merged['disabled_slide_keys'] = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): string => trim((string) $v), $rawDisabled),
            static fn (string $v): bool => $v !== '',
        )));

        return $merged;
    }
}

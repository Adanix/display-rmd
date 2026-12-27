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
        'friday_schedule',
        'finance_balance',
        'finance_summary',
        'kultum_malam_ahad',
        'kultum_jumat_pagi',
        'phbi_countdown',
        'gallery',
        'event',
        'announcement',
        'lelayu',
        'education',
        'donation_instruction',
        'ramadan_tarawih',
        'ramadan_kuliah_subuh',
        'ramadan_buka_bersama',
        'ramadan_activity',
        'ramadan_finance',
        'serambi_booking',
        'qurban',
    ];

    /** @var list<string> */
    public const CORE_SLIDE_TYPES = [
        'friday_schedule',
        'finance_balance',
        'finance_summary',
        'kultum_malam_ahad',
        'kultum_jumat_pagi',
        'phbi_countdown',
        'gallery',
    ];

    /** @var list<string> */
    public const TICKER_SEPARATORS = ['•', '✦', '—', '|'];

    /** @var list<string> */
    public const TICKER_FONT_SCALES = ['sm', 'normal', 'lg'];

    /** @var list<string> */
    public const THEMES = ['navy', 'paper', 'nusantara', 'walnut'];

    /** @var list<string> */
    public const TIME_MODES = ['auto', 'day', 'night'];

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
            'ticker_speed_px_per_sec' => 55,
            'ticker_pause_seconds' => 2,
            'ticker_static_mode' => false,
            'ticker_static_interval_seconds' => 12,
            'ticker_separator' => '•',
            'ticker_font_scale' => 'normal',
            'default_slide_duration_seconds' => 25,
            'qris_pin_enabled' => false,
            'playlist_paused' => false,
            'playlist_shuffle' => false,
            'pinned_slide_id' => null,
            'skip_nonce' => 0,
            'friday_show_next_week' => false,
            'display_language' => 'id',
            'theme' => 'navy',
            'time_mode' => 'auto',
            'auto_night_mode' => true,
            'hide_cursor_kiosk' => true,
            'serambi_public_booking_enabled' => true,
            'serambi_auto_approve_public' => true,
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

        $merged['ticker_speed_px_per_sec'] = max(
            (int) config('masjid.display.min_ticker_speed_px_per_sec', 18),
            min(
                (int) config('masjid.display.max_ticker_speed_px_per_sec', 160),
                (int) ($merged['ticker_speed_px_per_sec'] ?? 55)
            )
        );
        $merged['ticker_pause_seconds'] = max(0, min(15, (int) ($merged['ticker_pause_seconds'] ?? 2)));
        $merged['ticker_static_interval_seconds'] = max(6, min(30, (int) ($merged['ticker_static_interval_seconds'] ?? 12)));

        if (! in_array($merged['ticker_separator'] ?? '•', self::TICKER_SEPARATORS, true)) {
            $merged['ticker_separator'] = '•';
        }
        if (! in_array($merged['ticker_font_scale'] ?? 'normal', self::TICKER_FONT_SCALES, true)) {
            $merged['ticker_font_scale'] = 'normal';
        }
        if (! in_array($merged['theme'] ?? 'navy', self::THEMES, true)) {
            $merged['theme'] = 'navy';
        }
        $rawTimeMode = $raw['time_mode'] ?? null;
        if (is_string($rawTimeMode) && in_array($rawTimeMode, self::TIME_MODES, true)) {
            $merged['time_mode'] = $rawTimeMode;
            $merged['auto_night_mode'] = $rawTimeMode === 'auto';
        } else {
            $autoNight = (bool) ($merged['auto_night_mode'] ?? true);
            $merged['auto_night_mode'] = $autoNight;
            $merged['time_mode'] = $autoNight ? 'auto' : 'day';
        }
        $merged['serambi_public_booking_enabled'] = (bool) ($merged['serambi_public_booking_enabled'] ?? true);
        $merged['serambi_auto_approve_public'] = (bool) ($merged['serambi_auto_approve_public'] ?? true);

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

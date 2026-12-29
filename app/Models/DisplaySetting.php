<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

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
        'ramadan_tarawih',
        'ramadan_kuliah_subuh',
        'ramadan_buka_bersama',
        'serambi_booking',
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
    public const TICKER_SEPARATORS = ['|', '•', '✦', '—'];

    /** @var list<string> */
    public const TICKER_FONT_SCALES = ['sm', 'normal', 'lg'];

    /** @var list<string> */
    public const THEMES = ['sky', 'navy', 'paper', 'nusantara', 'walnut'];

    /** @var list<string> */
    public const TIME_MODES = ['auto', 'day', 'night'];

    /** @var list<string> */
    public const DEFAULT_ADAB_ITEMS = [
        'Datang lebih awal',
        'Matikan handphone',
        'Jaga kebersihan',
        'Berpakaian sopan',
    ];

    /** @var list<array{text: string, source: string}> */
    public const DEFAULT_QUOTES = [
        [
            'text' => 'Sesungguhnya, hanya dengan mengingat Allah hati menjadi tenang.',
            'source' => 'QS. Ar-Ra’d: 28',
        ],
        [
            'text' => 'Dirikanlah shalat untuk mengingat-Ku.',
            'source' => 'QS. Thaha: 14',
        ],
        [
            'text' => 'Sesungguhnya shalat itu mencegah dari perbuatan keji dan mungkar.',
            'source' => 'QS. Al-‘Ankabut: 45',
        ],
        [
            'text' => 'Sebaik-baik manusia adalah yang paling bermanfaat bagi manusia lain.',
            'source' => 'HR. Ahmad & Ath-Thabrani',
        ],
        [
            'text' => 'Kebersihan adalah sebagian dari iman.',
            'source' => 'HR. Muslim',
        ],
        [
            'text' => 'Shalat berjamaah lebih utama dua puluh tujuh derajat daripada shalat sendirian.',
            'source' => 'HR. Bukhari & Muslim',
        ],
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
            'ticker_speed_px_per_sec' => 55,
            'ticker_pause_seconds' => 2,
            'ticker_static_mode' => false,
            'ticker_static_interval_seconds' => 12,
            'ticker_separator' => '|',
            'ticker_font_scale' => 'normal',
            'default_slide_duration_seconds' => 25,
            'playlist_paused' => false,
            'playlist_shuffle' => false,
            'pinned_slide_id' => null,
            'skip_nonce' => 0,
            'friday_show_next_week' => false,
            'display_language' => 'id',
            'theme' => 'sky',
            'time_mode' => 'auto',
            'auto_night_mode' => true,
            'hide_cursor_kiosk' => true,
            'serambi_public_booking_enabled' => true,
            'serambi_auto_approve_public' => false,
            'arch_image_media_id' => null,
            'show_cash_widget' => true,
            'left_quote_text' => self::DEFAULT_QUOTES[0]['text'],
            'left_quote_source' => self::DEFAULT_QUOTES[0]['source'],
            'left_quotes' => self::DEFAULT_QUOTES,
            'quote_rotation_seconds' => 15,
            'adab_items' => self::DEFAULT_ADAB_ITEMS,
            'enabled_slide_types' => self::defaultSlideTypes(),
            'disabled_slide_keys' => [],
        ];
    }

    /**
     * Atomically mutate a mosque's display_settings JSON inside a transaction with row lock.
     *
     * @param  callable(array<string, mixed>, self): array<string, mixed>  $mutator
     * @return array{setting: self, before: array<string, mixed>, after: array<string, mixed>}
     */
    public static function mutateLocked(Mosque $mosque, ?User $actor, callable $mutator): array
    {
        return DB::transaction(function () use ($mosque, $actor, $mutator): array {
            $setting = self::query()
                ->where('mosque_id', $mosque->id)
                ->lockForUpdate()
                ->first();

            if ($setting === null) {
                $setting = self::query()->create([
                    'mosque_id' => $mosque->id,
                    'settings' => self::defaultSettings(),
                    'version' => 1,
                    'updated_by' => $actor?->id,
                ]);
            }

            $before = self::normalizeSettings($setting->settings ?? []);
            $next = self::normalizeSettings($mutator($before, $setting));

            $setting->update([
                'settings' => $next,
                'version' => $setting->version + 1,
                'updated_by' => $actor?->id,
            ]);

            return [
                'setting' => $setting->fresh() ?? $setting,
                'before' => $before,
                'after' => $next,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function normalizeSettings(array $raw): array
    {
        $defaults = self::defaultSettings();
        $merged = array_merge($defaults, array_intersect_key($raw, $defaults));

        $merged['default_slide_duration_seconds'] = max(
            (int) config('masjid.display.min_slide_duration_seconds', 15),
            min(
                (int) config('masjid.display.max_slide_duration_seconds', 90),
                (int) ($merged['default_slide_duration_seconds'] ?? 25)
            )
        );
        if (! in_array($merged['display_language'] ?? 'id', ['id', 'en'], true)) {
            $merged['display_language'] = 'id';
        }

        $merged['ticker_speed_px_per_sec'] = max(
            (int) config('masjid.display.min_ticker_speed_px_per_sec', 18),
            min(
                (int) config('masjid.display.max_ticker_speed_px_per_sec', 160),
                (int) ($merged['ticker_speed_px_per_sec'] ?? 55)
            )
        );
        $merged['ticker_pause_seconds'] = max(0, min(15, (int) ($merged['ticker_pause_seconds'] ?? 2)));
        $merged['ticker_static_interval_seconds'] = max(6, min(30, (int) ($merged['ticker_static_interval_seconds'] ?? 12)));

        if (! in_array($merged['ticker_separator'] ?? '|', self::TICKER_SEPARATORS, true)) {
            $merged['ticker_separator'] = '|';
        }
        if (! in_array($merged['ticker_font_scale'] ?? 'normal', self::TICKER_FONT_SCALES, true)) {
            $merged['ticker_font_scale'] = 'normal';
        }
        if (! in_array($merged['theme'] ?? 'sky', self::THEMES, true)) {
            $merged['theme'] = 'sky';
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
        $merged['serambi_auto_approve_public'] = (bool) ($merged['serambi_auto_approve_public'] ?? false);

        $archId = trim((string) ($merged['arch_image_media_id'] ?? ''));
        $merged['arch_image_media_id'] = $archId !== '' ? $archId : null;
        $merged['show_cash_widget'] = (bool) ($merged['show_cash_widget'] ?? true);

        $quoteText = trim((string) ($merged['left_quote_text'] ?? ''));
        $merged['left_quote_text'] = $quoteText !== ''
            ? $quoteText
            : self::DEFAULT_QUOTES[0]['text'];

        $quoteSource = trim((string) ($merged['left_quote_source'] ?? ''));
        $merged['left_quote_source'] = $quoteSource !== ''
            ? $quoteSource
            : self::DEFAULT_QUOTES[0]['source'];

        $normalizedQuotes = [];
        if (is_array($raw['left_quotes'] ?? null)) {
            foreach ($raw['left_quotes'] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $qText = trim((string) ($item['text'] ?? ''));
                $qSource = trim((string) ($item['source'] ?? ''));
                if ($qText !== '') {
                    $normalizedQuotes[] = [
                        'text' => $qText,
                        'source' => $qSource,
                    ];
                }
            }
        }

        if ($normalizedQuotes === []) {
            $normalizedQuotes = self::DEFAULT_QUOTES;
            if (array_key_exists('left_quote_text', $raw) || array_key_exists('left_quote_source', $raw)) {
                $normalizedQuotes[0] = [
                    'text' => $merged['left_quote_text'],
                    'source' => $merged['left_quote_source'],
                ];
            }
        } else {
            $normalizedQuotes = array_slice($normalizedQuotes, 0, 10);
            $merged['left_quote_text'] = $normalizedQuotes[0]['text'];
            $merged['left_quote_source'] = $normalizedQuotes[0]['source'];
        }

        $merged['left_quotes'] = $normalizedQuotes;
        $merged['quote_rotation_seconds'] = max(8, min(60, (int) ($merged['quote_rotation_seconds'] ?? 15)));

        $rawAdab = is_array($raw['adab_items'] ?? null) ? $raw['adab_items'] : self::DEFAULT_ADAB_ITEMS;
        $cleanAdab = array_values(array_slice(array_filter(
            array_map(static fn (mixed $v): string => trim((string) $v), $rawAdab),
            static fn (string $v): bool => $v !== '',
        ), 0, 4));
        $merged['adab_items'] = $cleanAdab !== [] ? $cleanAdab : self::DEFAULT_ADAB_ITEMS;
        unset($merged['weather_enabled'], $merged['weather_provider'], $merged['weather_bmkg_adm4']);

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

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NoticeSeverity;
use App\Events\EmergencyOverridePublished;
use App\Http\Controllers\Controller;
use App\Models\DisplayOverride;
use App\Models\DisplaySetting;
use App\Models\DisplaySnapshot;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PlaylistEntry;
use App\Models\RunningText;
use App\Models\TvDevice;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Display\PlaylistResolver;
use App\Services\Display\SlideCatalogService;
use App\Services\Media\MediaProcessingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DisplayController extends Controller
{
    public function __construct(
        private readonly DisplaySnapshotService $snapshotService,
        private readonly PlaylistResolver $playlistResolver,
        private readonly SlideCatalogService $slideCatalog,
        private readonly MediaProcessingService $mediaService,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $livePayload = $this->snapshotService->currentLivePayload($mosque);
        $currentSnapshot = DisplaySnapshot::query()
            ->forMosque($mosque->id)
            ->where('is_current', true)
            ->first();
        $devices = TvDevice::query()->forMosque($mosque->id)->orderBy('name')->get();
        $activeOverrides = DisplayOverride::query()
            ->forMosque($mosque->id)
            ->activeAt(now()->utc())
            ->orderByDesc('created_at')
            ->get();

        return view('admin.display.index', [
            'livePayload' => $livePayload,
            'currentSnapshot' => $currentSnapshot,
            'devices' => $devices,
            'activeOverrides' => $activeOverrides,
        ]);
    }

    public function preview(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $livePayload = $this->snapshotService->currentLivePayload($mosque);

        return view('admin.display.preview', [
            'initialSnapshot' => $livePayload,
            'mosque' => $mosque,
        ]);
    }

    public function previewFrame(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $livePayload = $this->snapshotService->currentLivePayload($mosque);

        $requestedTheme = $request->query('theme');
        if (is_string($requestedTheme) && in_array($requestedTheme, DisplaySetting::THEMES, true)) {
            $livePayload['display_settings']['theme'] = $requestedTheme;
        }

        $requestedTimeMode = $request->query('time_mode');
        if (is_string($requestedTimeMode) && in_array($requestedTimeMode, DisplaySetting::TIME_MODES, true)) {
            $livePayload['display_settings']['time_mode'] = $requestedTimeMode;
            $livePayload['display_settings']['auto_night_mode'] = $requestedTimeMode === 'auto';
        }

        return view('tv.player', [
            'device' => null,
            'mosque' => $mosque,
            'initialSnapshot' => $livePayload,
            'isPreview' => true,
            'displayMode' => 'preview',
        ]);
    }

    public function applyTheme(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in(DisplaySetting::THEMES)],
            'time_mode' => ['nullable', 'string', Rule::in(DisplaySetting::TIME_MODES)],
            'auto_night_mode' => ['nullable', 'boolean'],
        ]);

        $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $before) use ($request, $validated): array {
            if ($request->filled('time_mode')) {
                $timeMode = (string) $validated['time_mode'];
                $autoNightMode = $timeMode === 'auto';
            } elseif ($request->has('auto_night_mode')) {
                $autoNightMode = $request->boolean('auto_night_mode');
                $timeMode = $autoNightMode ? 'auto' : 'day';
            } else {
                $timeMode = (string) ($before['time_mode'] ?? 'auto');
                $autoNightMode = $timeMode === 'auto';
            }

            return array_merge($before, [
                'theme' => $validated['theme'],
                'time_mode' => $timeMode,
                'auto_night_mode' => $autoNightMode,
            ]);
        });

        $this->audit->record(
            action: 'display.theme_updated',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $result['setting'],
            before: ['theme' => $result['before']['theme'], 'time_mode' => $result['before']['time_mode']],
            after: ['theme' => $result['after']['theme'], 'time_mode' => $result['after']['time_mode']],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Tema dan mode siang/malam berhasil diterapkan ke layar TV utama.');
    }

    public function publishNow(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $this->snapshotService->publish($mosque, $user);

        $hasOnlineDevice = TvDevice::query()
            ->forMosque($mosque->id)
            ->whereNull('revoked_at')
            ->where('last_seen_at', '>=', now()->subSeconds((int) config('masjid.display.offline_threshold_seconds', 150)))
            ->exists();

        return back()->with('status', $hasOnlineDevice ? __('masjid.messages.published_live') : __('masjid.messages.published_offline'));
    }

    public function togglePause(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $current): array {
            $current['playlist_paused'] = ! (bool) $current['playlist_paused'];

            return $current;
        });

        $this->audit->record(
            action: 'display.playlist_pause_toggled',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $result['setting'],
            after: ['playlist_paused' => $result['after']['playlist_paused']],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function skipSlide(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $current): array {
            $current['skip_nonce'] = ((int) ($current['skip_nonce'] ?? 0)) + 1;

            return $current;
        });

        $this->audit->record(
            action: 'display.slide_skipped',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $result['setting'],
            after: ['skip_nonce' => $result['after']['skip_nonce']],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.published_live'));
    }

    public function playlistIndex(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1]
        );
        $normalized = DisplaySetting::normalizeSettings($setting->settings ?? []);

        $catalog = $this->slideCatalog->buildCatalog(
            $mosque,
            $normalized,
            now()->utc(),
            $this->playlistResolver,
        );

        return view('admin.display.playlist', [
            'catalog' => $catalog,
            'settings' => $normalized,
            'defaultDuration' => (int) ($normalized['default_slide_duration_seconds'] ?? 25),
        ]);
    }

    public function updateSlideTypes(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        if ($request->filled('single_type')) {
            $validated = $request->validate([
                'single_type' => ['required', 'string', 'in:'.implode(',', DisplaySetting::SLIDE_TYPES)],
                'enabled' => ['nullable', 'boolean'],
            ]);

            $singleType = $validated['single_type'];
            $singleEnabled = $request->boolean('enabled');

            $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($singleType, $singleEnabled): array {
                $current['enabled_slide_types'][$singleType] = $singleEnabled;

                return $current;
            });
        } else {
            $request->validate([
                'enabled_slide_types' => ['present', 'array'],
            ]);

            $submitted = $request->input('enabled_slide_types', []);
            $nextTypes = [];
            foreach (DisplaySetting::SLIDE_TYPES as $type) {
                $nextTypes[$type] = is_array($submitted) && ! empty($submitted[$type]);
            }

            $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($nextTypes): array {
                $current['enabled_slide_types'] = $nextTypes;

                return $current;
            });
        }

        $this->audit->record(
            action: 'display.slide_types_updated',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $result['setting'],
            before: ['enabled_slide_types' => $result['before']['enabled_slide_types']],
            after: ['enabled_slide_types' => $result['after']['enabled_slide_types']],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function toggleSlideVisibility(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'slide_key' => ['required', 'string', 'max:120'],
            'visible' => ['required', 'boolean'],
        ]);

        $slideKey = trim($validated['slide_key']);
        abort_unless($this->slideCatalog->slideBelongsToMosque($mosque, $slideKey), 404);

        $makeVisible = $request->boolean('visible');
        $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($makeVisible, $slideKey): array {
            $disabled = $current['disabled_slide_keys'];
            if ($makeVisible) {
                $disabled = array_values(array_filter($disabled, static fn (string $k): bool => $k !== $slideKey));
            } elseif (! in_array($slideKey, $disabled, true)) {
                $disabled[] = $slideKey;
            }
            $current['disabled_slide_keys'] = array_values(array_unique($disabled));

            return $current;
        });

        $entry = $this->slideCatalog->findEntryBySlideKey($mosque, $slideKey);
        if ($entry !== null) {
            $entry->update([
                'enabled' => $makeVisible,
                'updated_by' => $user->id,
            ]);
        }

        $this->audit->record(
            action: $makeVisible ? 'display.slide_shown' : 'display.slide_hidden',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $result['setting'],
            after: ['slide_key' => $slideKey, 'visible' => $makeVisible],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', $makeVisible ? 'Slide berhasil diaktifkan dan ditampilkan di layar TV.' : 'Slide berhasil disembunyikan dari layar TV.');
    }

    public function bulkSlideVisibility(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'action' => ['required', 'in:enable_all,disable_all'],
            'slide_type' => ['nullable', 'string', 'in:'.implode(',', DisplaySetting::SLIDE_TYPES)],
        ]);

        $enable = $validated['action'] === 'enable_all';
        $filterType = $validated['slide_type'] ?? null;

        $targetKeys = [];
        $result = DisplaySetting::mutateLocked($mosque, $user, function (array $current) use ($mosque, $enable, $filterType, &$targetKeys): array {
            $catalog = $this->slideCatalog->buildCatalog($mosque, $current, now()->utc(), $this->playlistResolver);

            foreach ($catalog['slides'] as $slide) {
                if ($filterType === null || $slide['type'] === $filterType) {
                    $targetKeys[] = $slide['slide_key'];
                }
            }

            if ($filterType === null) {
                foreach (DisplaySetting::SLIDE_TYPES as $type) {
                    $current['enabled_slide_types'][$type] = $enable;
                }
                $current['disabled_slide_keys'] = $enable ? [] : array_values(array_unique($targetKeys));
            } else {
                $current['enabled_slide_types'][$filterType] = $enable;
                $disabled = $current['disabled_slide_keys'];
                if ($enable) {
                    $disabled = array_values(array_diff($disabled, $targetKeys));
                } else {
                    $disabled = array_values(array_unique(array_merge($disabled, $targetKeys)));
                }
                $current['disabled_slide_keys'] = $disabled;
            }

            return $current;
        });

        foreach ($targetKeys as $key) {
            $entry = $this->slideCatalog->findEntryBySlideKey($mosque, $key);
            if ($entry !== null) {
                $entry->update([
                    'enabled' => $enable,
                    'updated_by' => $user->id,
                ]);
            }
        }

        $this->audit->record(
            action: 'display.slides_bulk_visibility',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $result['setting'],
            after: ['action' => $validated['action'], 'slide_type' => $filterType, 'count' => count($targetKeys)],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', $enable ? 'Semua slide yang dipilih berhasil ditampilkan di layar TV.' : 'Semua slide yang dipilih berhasil disembunyikan dari layar TV.');
    }

    public function reorderSlide(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'slide_key' => ['required', 'string', 'max:120'],
            'direction' => ['required', 'in:up,down'],
        ]);

        $slideKey = trim($validated['slide_key']);
        abort_unless($this->slideCatalog->slideBelongsToMosque($mosque, $slideKey), 404);

        $setting = $this->getOrCreateDisplaySetting($mosque, $user);
        $current = DisplaySetting::normalizeSettings($setting->settings ?? []);
        $catalog = $this->slideCatalog->buildCatalog($mosque, $current, now()->utc(), $this->playlistResolver);

        $keys = [];
        $durations = [];
        $enabledMap = [];
        $labels = [];
        foreach ($catalog['slides'] as $slide) {
            $k = $slide['slide_key'];
            $keys[] = $k;
            $durations[$k] = (int) $slide['duration_seconds'];
            $enabledMap[$k] = (bool) $slide['slide_enabled'];
            $labels[$k] = (string) $slide['title'];
        }

        $idx = array_search($slideKey, $keys, true);
        if ($idx !== false) {
            $swapIdx = $validated['direction'] === 'up' ? $idx - 1 : $idx + 1;
            if ($swapIdx >= 0 && $swapIdx < count($keys)) {
                [$keys[$idx], $keys[$swapIdx]] = [$keys[$swapIdx], $keys[$idx]];
                $this->slideCatalog->syncPlaylistOrder($mosque, $keys, $user, $durations, $enabledMap, $labels);

                $this->audit->record(
                    action: 'display.slide_reordered',
                    mosqueId: $mosque->id,
                    actorUser: $user,
                    after: ['slide_key' => $slideKey, 'direction' => $validated['direction']],
                );

                $this->snapshotService->publish($mosque, $user);
            }
        }

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function updateSlideDuration(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'slide_key' => ['required', 'string', 'max:120'],
            'duration_seconds' => ['required', 'integer', 'between:15,90'],
            'label' => ['nullable', 'string', 'max:160'],
        ]);

        $slideKey = trim($validated['slide_key']);
        abort_unless($this->slideCatalog->slideBelongsToMosque($mosque, $slideKey), 404);

        $setting = $this->getOrCreateDisplaySetting($mosque, $user);
        $current = DisplaySetting::normalizeSettings($setting->settings ?? []);
        $isEnabled = ! in_array($slideKey, $current['disabled_slide_keys'], true);

        $entry = $this->slideCatalog->upsertEntryForSlide(
            mosque: $mosque,
            slideKey: $slideKey,
            actor: $user,
            durationSeconds: (int) $validated['duration_seconds'],
            enabled: $isEnabled,
            label: $validated['label'] ?? null,
        );

        $this->audit->record(
            action: 'display.slide_duration_updated',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $entry,
            after: ['slide_key' => $slideKey, 'duration_seconds' => $entry->duration_seconds],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function playlistUpdate(Request $request, PlaylistEntry $playlistEntry): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        abort_unless($playlistEntry->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'duration_seconds' => ['required', 'integer', 'between:15,90'],
            'position' => ['required', 'integer', 'min:1'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $enabled = $request->boolean('enabled');

        DB::transaction(function () use ($mosque, $playlistEntry, $validated, $enabled, $user): void {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();
            $lockedEntry = PlaylistEntry::query()->whereKey($playlistEntry->id)->lockForUpdate()->firstOrFail();

            $newPos = (int) $validated['position'];
            if ($newPos !== $lockedEntry->position) {
                $conflict = PlaylistEntry::query()
                    ->forMosque($mosque->id)
                    ->where('position', $newPos)
                    ->where('id', '!=', $lockedEntry->id)
                    ->lockForUpdate()
                    ->first();

                if ($conflict !== null) {
                    $tempPos = ((int) PlaylistEntry::query()->forMosque($mosque->id)->max('position')) + 100;
                    $oldPos = $lockedEntry->position;
                    $conflict->update(['position' => $tempPos]);
                    $lockedEntry->update(['position' => $newPos]);
                    $conflict->update(['position' => $oldPos]);
                } else {
                    $lockedEntry->position = $newPos;
                }
            }

            $lockedEntry->duration_seconds = (int) $validated['duration_seconds'];
            $lockedEntry->enabled = $enabled;
            $lockedEntry->updated_by = $user->id;
            $lockedEntry->save();
        });

        $playlistEntry->refresh();
        $slideKey = $this->slideCatalog->canonicalKeyForEntry($playlistEntry);
        if ($slideKey !== null) {
            $this->syncDisabledKey($mosque, $user, $slideKey, $enabled);
        }

        $this->audit->record('display.playlist_updated', $mosque->id, $user, target: $playlistEntry, after: $playlistEntry->only(['position', 'duration_seconds', 'enabled']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function playlistDestroy(Request $request, PlaylistEntry $playlistEntry): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        abort_unless($playlistEntry->mosque_id === $mosque->id, 404);

        $slideKey = $this->slideCatalog->canonicalKeyForEntry($playlistEntry);
        $entryId = $playlistEntry->id;
        $playlistEntry->delete();

        if ($slideKey !== null) {
            $this->syncDisabledKey($mosque, $user, $slideKey, true);
        }

        $this->audit->record('display.playlist_reset', $mosque->id, $user, target: PlaylistEntry::class, targetId: $entryId);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Pengaturan khusus slide dikembalikan ke pengaturan otomatis.');
    }

    public function settingsEdit(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1]
        );

        $runningTexts = RunningText::query()
            ->forMosque($mosque->id)
            ->orderBy('position')
            ->get();

        $archImages = MediaAsset::query()
            ->forMosque($mosque->id)
            ->where('status', 'approved')
            ->where('kind', 'image')
            ->orderByDesc('created_at')
            ->get(['id', 'title']);

        return view('admin.display.settings', [
            'settings' => DisplaySetting::normalizeSettings($setting->settings ?? []),
            'runningTexts' => $runningTexts,
            'archImages' => $archImages,
        ]);
    }

    public function settingsUpdate(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'default_slide_duration_seconds' => ['required', 'integer', 'between:15,90'],
            'ticker_speed_px_per_sec' => ['required', 'integer', 'between:18,160'],
            'ticker_pause_seconds' => ['required', 'integer', 'between:0,15'],
            'ticker_static_interval_seconds' => ['required', 'integer', 'between:6,30'],
            'ticker_separator' => ['nullable', 'string', Rule::in(DisplaySetting::TICKER_SEPARATORS)],
            'ticker_font_scale' => ['nullable', 'string', Rule::in(DisplaySetting::TICKER_FONT_SCALES)],
            'theme' => ['nullable', 'string', Rule::in(DisplaySetting::THEMES)],
            'time_mode' => ['nullable', 'string', Rule::in(DisplaySetting::TIME_MODES)],
            'auto_night_mode' => ['nullable', 'boolean'],
            'display_language' => ['required', 'in:id,en'],
            'show_ticker' => ['nullable', 'boolean'],
            'ticker_static_mode' => ['nullable', 'boolean'],
            'friday_show_next_week' => ['nullable', 'boolean'],
            'playlist_shuffle' => ['nullable', 'boolean'],
            'hide_cursor_kiosk' => ['nullable', 'boolean'],
            'arch_image_media_id' => ['nullable', 'string', Rule::exists('media_assets', 'id')->where('mosque_id', $mosque->id)->where('status', 'approved')->where('kind', 'image')->whereNull('deleted_at')],
            'show_cash_widget' => ['nullable', 'boolean'],
            'left_quote_text' => ['nullable', 'string', 'max:260'],
            'left_quote_source' => ['nullable', 'string', 'max:80'],
            'left_quotes' => ['nullable', 'array', 'max:10'],
            'left_quotes.*.text' => ['nullable', 'string', 'max:260'],
            'left_quotes.*.source' => ['nullable', 'string', 'max:80'],
            'quote_rotation_seconds' => ['nullable', 'integer', 'between:8,60'],
            'adab_items' => ['nullable', 'array', 'max:4'],
            'adab_items.*' => ['nullable', 'string', 'max:40'],
        ]);

        $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $before) use ($request, $validated): array {
            if ($request->filled('time_mode')) {
                $timeMode = (string) $validated['time_mode'];
                $autoNightMode = $timeMode === 'auto';
            } elseif ($request->has('auto_night_mode')) {
                $autoNightMode = $request->boolean('auto_night_mode');
                $timeMode = $autoNightMode ? 'auto' : 'day';
            } else {
                $timeMode = (string) ($before['time_mode'] ?? 'auto');
                $autoNightMode = $timeMode === 'auto';
            }

            $archImageId = $request->exists('arch_image_media_id')
                ? (trim((string) ($validated['arch_image_media_id'] ?? '')) ?: null)
                : ($before['arch_image_media_id'] ?? null);

            $adabItems = $request->exists('adab_items')
                ? array_values(array_filter(
                    array_map(static fn (mixed $v): string => trim((string) $v), $validated['adab_items'] ?? []),
                    static fn (string $v): bool => $v !== '',
                ))
                : ($before['adab_items'] ?? DisplaySetting::DEFAULT_ADAB_ITEMS);

            $leftQuotes = $before['left_quotes'] ?? DisplaySetting::DEFAULT_QUOTES;
            if ($request->exists('left_quotes')) {
                $parsedQuotes = [];
                foreach ($validated['left_quotes'] ?? [] as $item) {
                    $qText = trim((string) ($item['text'] ?? ''));
                    $qSource = trim((string) ($item['source'] ?? ''));
                    if ($qText !== '') {
                        $parsedQuotes[] = [
                            'text' => $qText,
                            'source' => $qSource,
                        ];
                    }
                }
                $leftQuotes = $parsedQuotes !== [] ? array_slice($parsedQuotes, 0, 10) : DisplaySetting::DEFAULT_QUOTES;
            } elseif ($request->exists('left_quote_text') || $request->exists('left_quote_source')) {
                $qText = trim((string) ($validated['left_quote_text'] ?? ''));
                $qSource = trim((string) ($validated['left_quote_source'] ?? ''));
                if ($qText !== '') {
                    $leftQuotes[0] = [
                        'text' => $qText,
                        'source' => $qSource,
                    ];
                }
            }

            return array_merge($before, [
                'default_slide_duration_seconds' => (int) $validated['default_slide_duration_seconds'],
                'ticker_speed_px_per_sec' => (int) $validated['ticker_speed_px_per_sec'],
                'ticker_pause_seconds' => (int) $validated['ticker_pause_seconds'],
                'ticker_static_interval_seconds' => (int) $validated['ticker_static_interval_seconds'],
                'ticker_separator' => $validated['ticker_separator'] ?? $before['ticker_separator'] ?? '|',
                'ticker_font_scale' => $validated['ticker_font_scale'] ?? $before['ticker_font_scale'] ?? 'normal',
                'theme' => $validated['theme'] ?? $before['theme'] ?? 'sky',
                'time_mode' => $timeMode,
                'auto_night_mode' => $autoNightMode,
                'display_language' => $validated['display_language'],
                'show_ticker' => $request->boolean('show_ticker'),
                'ticker_static_mode' => $request->boolean('ticker_static_mode'),
                'friday_show_next_week' => $request->boolean('friday_show_next_week'),
                'playlist_shuffle' => $request->has('playlist_shuffle') ? $request->boolean('playlist_shuffle') : (bool) ($before['playlist_shuffle'] ?? false),
                'hide_cursor_kiosk' => $request->boolean('hide_cursor_kiosk'),
                'arch_image_media_id' => $archImageId,
                'show_cash_widget' => $request->exists('show_cash_widget') ? $request->boolean('show_cash_widget') : (bool) ($before['show_cash_widget'] ?? true),
                'left_quote_text' => $leftQuotes[0]['text'] ?? DisplaySetting::DEFAULT_QUOTES[0]['text'],
                'left_quote_source' => $leftQuotes[0]['source'] ?? DisplaySetting::DEFAULT_QUOTES[0]['source'],
                'left_quotes' => $leftQuotes,
                'quote_rotation_seconds' => (int) ($validated['quote_rotation_seconds'] ?? $before['quote_rotation_seconds'] ?? 15),
                'adab_items' => $adabItems,
            ]);
        });

        $this->mediaService->syncUsage($result['after']['arch_image_media_id'], Mosque::class, $mosque->id, 'arch_image');
        $mosque->update(['display_language' => $validated['display_language']]);

        $this->audit->record('display.settings_updated', $mosque->id, $user, target: $result['setting'], before: $result['before'], after: $result['after']);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function storeRunningText(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $endsAtRules = ['nullable', 'date'];
        if ($request->filled('starts_at') && $request->filled('ends_at')) {
            $endsAtRules[] = 'after:starts_at';
        }

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:180'],
            'priority' => ['nullable', 'integer', 'between:0,100'],
            'enabled' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => $endsAtRules,
        ]);

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $nextPos = ((int) RunningText::query()->forMosque($mosque->id)->max('position')) + 1;

        $rt = RunningText::query()->create([
            'mosque_id' => $mosque->id,
            'text' => trim($validated['text']),
            'priority' => (int) ($validated['priority'] ?? 10),
            'position' => $nextPos,
            'enabled' => $request->has('enabled') ? $request->boolean('enabled') : true,
            'starts_at' => isset($validated['starts_at']) && $validated['starts_at'] !== ''
                ? CarbonImmutable::parse($validated['starts_at'], $tz)->utc()
                : null,
            'ends_at' => isset($validated['ends_at']) && $validated['ends_at'] !== ''
                ? CarbonImmutable::parse($validated['ends_at'], $tz)->utc()
                : null,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->audit->record('display.running_text_created', $mosque->id, $user, target: $rt, after: ['text' => $rt->text, 'enabled' => $rt->enabled]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function updateRunningText(Request $request, RunningText $runningText): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        abort_unless($runningText->mosque_id === $mosque->id, 404);

        $endsAtRules = ['nullable', 'date'];
        if ($request->filled('starts_at') && $request->filled('ends_at')) {
            $endsAtRules[] = 'after:starts_at';
        }

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:180'],
            'priority' => ['nullable', 'integer', 'between:0,100'],
            'enabled' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => $endsAtRules,
        ]);

        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $before = $runningText->only(['text', 'priority', 'enabled', 'starts_at', 'ends_at']);

        $runningText->update([
            'text' => trim($validated['text']),
            'priority' => (int) ($validated['priority'] ?? $runningText->priority),
            'enabled' => $request->boolean('enabled'),
            'starts_at' => isset($validated['starts_at']) && $validated['starts_at'] !== ''
                ? CarbonImmutable::parse($validated['starts_at'], $tz)->utc()
                : null,
            'ends_at' => isset($validated['ends_at']) && $validated['ends_at'] !== ''
                ? CarbonImmutable::parse($validated['ends_at'], $tz)->utc()
                : null,
            'updated_by' => $user->id,
        ]);

        $this->audit->record('display.running_text_updated', $mosque->id, $user, target: $runningText, before: $before, after: $runningText->only(['text', 'priority', 'enabled']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function toggleRunningText(Request $request, RunningText $runningText): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        abort_unless($runningText->mosque_id === $mosque->id, 404);

        $nextEnabled = ! $runningText->enabled;
        $runningText->update([
            'enabled' => $nextEnabled,
            'updated_by' => $user->id,
        ]);

        $this->audit->record('display.running_text_toggled', $mosque->id, $user, target: $runningText, after: ['enabled' => $nextEnabled]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', $nextEnabled ? 'Pesan teks berjalan diaktifkan.' : 'Pesan teks berjalan dinonaktifkan.');
    }

    public function reorderRunningText(Request $request, RunningText $runningText): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        abort_unless($runningText->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'direction' => ['required', 'in:up,down'],
        ]);

        $items = RunningText::query()
            ->forMosque($mosque->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->values();

        $idx = $items->search(fn (RunningText $rt): bool => $rt->id === $runningText->id);
        if ($idx !== false) {
            $swapIdx = $validated['direction'] === 'up' ? $idx - 1 : $idx + 1;
            if ($swapIdx >= 0 && $swapIdx < $items->count()) {
                $ordered = $items->all();
                [$ordered[$idx], $ordered[$swapIdx]] = [$ordered[$swapIdx], $ordered[$idx]];

                DB::transaction(function () use ($ordered, $user): void {
                    foreach ($ordered as $pos => $item) {
                        $item->update([
                            'position' => $pos + 1,
                            'updated_by' => $user->id,
                        ]);
                    }
                });

                $this->audit->record('display.running_text_reordered', $mosque->id, $user, target: $runningText, after: ['direction' => $validated['direction']]);
                $this->snapshotService->publish($mosque, $user);
            }
        }

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function destroyRunningText(Request $request, RunningText $runningText): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        abort_unless($runningText->mosque_id === $mosque->id, 404);

        $runningText->delete();
        $this->audit->record('display.running_text_deleted', $mosque->id, $user, target: RunningText::class, targetId: $runningText->id);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function storeEmergencyOverride(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(['safety', 'medical', 'disaster', 'security'])],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:1500'],
            'duration_minutes' => ['required', 'integer', 'between:1,60'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirm_critical' => ['accepted'],
            'show_on_reconnect' => ['nullable', 'boolean'],
        ]);

        $startsAt = now()->utc();
        $endsAt = $startsAt->copy()->addMinutes((int) $validated['duration_minutes']);

        $override = DisplayOverride::query()->create([
            'mosque_id' => $mosque->id,
            'level' => NoticeSeverity::Critical,
            'category' => $validated['category'],
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'show_on_reconnect' => $request->boolean('show_on_reconnect', true),
            'status' => 'active',
            'created_by' => $user->id,
            'confirmed_by' => $user->id,
            'reason' => trim($validated['reason']),
        ]);

        $this->audit->record('display.emergency_activated', $mosque->id, $user, target: $override, after: [
            'title' => $override->title,
            'ends_at' => $override->ends_at->toIso8601String(),
            'reason' => $override->reason,
        ]);

        $this->snapshotService->publish($mosque, $user);

        $broadcastDriver = (string) config('broadcasting.default', 'null');
        if (! in_array($broadcastDriver, ['null', 'log', ''], true)) {
            event(new EmergencyOverridePublished($mosque->id, $override->id, NoticeSeverity::Critical->value, $startsAt->toIso8601String()));
        }

        return back()->with('status', 'Pesan darurat kritis telah diaktifkan pada layar TV.');
    }

    public function destroyEmergencyOverride(Request $request, DisplayOverride $override): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        abort_unless($override->mosque_id === $mosque->id, 404);

        if ($override->status !== 'active') {
            return back()->with('status', 'Interupsi darurat ini sudah berakhir sebelumnya.');
        }

        $override->update([
            'status' => 'ended',
            'ended_by' => $user->id,
            'ended_at' => now()->utc(),
        ]);

        $this->audit->record('display.emergency_ended', $mosque->id, $user, target: $override, after: ['status' => 'ended']);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Interupsi darurat diakhiri. Layar TV kembali ke status waktu aktual.');
    }

    private function getOrCreateDisplaySetting(Mosque $mosque, User $user): DisplaySetting
    {
        return DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1, 'updated_by' => $user->id]
        );
    }

    private function syncDisabledKey(Mosque $mosque, User $user, string $slideKey, bool $enabled): void
    {
        DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($slideKey, $enabled): array {
            $disabled = $current['disabled_slide_keys'];

            if ($enabled) {
                $disabled = array_values(array_filter($disabled, static fn (string $k): bool => $k !== $slideKey));
            } elseif (! in_array($slideKey, $disabled, true)) {
                $disabled[] = $slideKey;
            }

            $current['disabled_slide_keys'] = array_values(array_unique($disabled));

            return $current;
        });
    }
}

@extends('layouts.tv')

@php
    $activeTheme = $initialSnapshot['display_settings']['theme'] ?? 'navy';
    if (! in_array($activeTheme, \App\Models\DisplaySetting::THEMES, true)) {
        $activeTheme = 'navy';
    }
    $autoNightMode = (bool) ($initialSnapshot['display_settings']['auto_night_mode'] ?? true);
    $timeModeSetting = $initialSnapshot['display_settings']['time_mode'] ?? ($autoNightMode ? 'auto' : 'day');
    if (! in_array($timeModeSetting, \App\Models\DisplaySetting::TIME_MODES, true)) {
        $timeModeSetting = $autoNightMode ? 'auto' : 'day';
    }
    $tz = $initialSnapshot['calendar']['timezone'] ?? ($mosque->timezone ?: 'Asia/Jakarta');
    $localNow = now()->setTimezone($tz);
    $nowMinutes = ((int) $localNow->format('H')) * 60 + (int) $localNow->format('i');

    $parseHhMm = static function (?string $value, int $fallback): int {
        if (! is_string($value) || ! preg_match('/^(\d{1,2}):(\d{2})/', trim($value), $m)) {
            return $fallback;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    };

    $syuruqMinutes = $parseHhMm($initialSnapshot['prayer_schedule']['times']['syuruq'] ?? null, 5 * 60 + 45);
    $maghribMinutes = $parseHhMm($initialSnapshot['prayer_schedule']['times']['maghrib'] ?? null, 18 * 60);
    $initialTimeMode = match ($timeModeSetting) {
        'day' => 'day',
        'night' => 'night',
        default => ($nowMinutes < $syuruqMinutes || $nowMinutes >= $maghribMinutes) ? 'night' : 'day',
    };

    $mode = $displayMode ?? 'paired';
    $isPreviewMode = $mode === 'preview' || (bool) ($isPreview ?? false);
    $isDebugSlides = (bool) ($debugSlides ?? false) && ! $isPreviewMode;
    $displayLang = $initialSnapshot['display_settings']['display_language'] ?? 'id';
@endphp

@section('title', $mosque->name.' — Layar Informasi Masjid')
@section('tv_theme', $activeTheme)
@section('tv_time_mode', $initialTimeMode)
@section('body_class', (! $isPreviewMode && ! $isDebugSlides && ($initialSnapshot['display_settings']['hide_cursor_kiosk'] ?? true)) ? 'tv-kiosk-cursor-hidden' : '')

@section('content')
    <div class="tv-portrait-notice" role="status">
        <h1 class="text-2xl font-bold">{{ $mosque->name }}</h1>
        <p class="text-lg">Layar TV masjid dirancang untuk orientasi lanskap 16:9 (1920×1080 atau 3840×2160). Putar orientasi layar ke lanskap.</p>
    </div>

    <div
        id="tvPlayerRoot"
        class="tv-shell relative box-border grid h-dvh w-full max-w-full grid-cols-[minmax(0,1fr)] grid-rows-[13dvh_minmax(0,1fr)_22.5dvh_auto] gap-0 overflow-hidden bg-[var(--color-canvas)] p-0"
        data-theme="{{ $activeTheme }}"
        data-time-mode="{{ $initialTimeMode }}"
        data-mode="{{ $mode }}"
        data-version-url="{{ $mode === 'preview' ? '' : ($mode === 'public' ? route('display.version') : route('tv.api.version')) }}"
        data-bootstrap-url="{{ $mode === 'preview' ? '' : ($mode === 'public' ? route('display.snapshot') : route('tv.api.bootstrap')) }}"
        data-snapshot-url="{{ $mode === 'preview' ? '' : ($mode === 'public' ? route('display.snapshot') : route('tv.api.snapshot')) }}"
        data-heartbeat-url="{{ $mode === 'paired' ? route('tv.api.heartbeat') : '' }}"
        data-ack-url="{{ $mode === 'paired' ? route('tv.api.acknowledgements') : '' }}"
        data-diagnostics-url="{{ $mode === 'paired' ? route('tv.diagnostics') : '' }}"
        data-pair-url="{{ $mode === 'paired' ? route('tv.pair') : '' }}"
        data-app-version="{{ config('masjid.app_version', '1.0.0') }}"
        @if ($isDebugSlides)
            data-debug-slides="1"
        @endif
        @if ($mode === 'public')
            style="--tv-public-bg-image: url('{{ asset('assets/image/taman_masjid.jpeg') }}');"
        @endif
    >
        {{-- Full-bleed Stage Backdrop (visible behind header/prayer outer corners & gallery slides) --}}
        <div id="tvStageBackdrop" class="tv-stage-backdrop col-start-1 row-start-1 row-span-3 relative z-0 flex min-h-0 min-w-0 items-center justify-center overflow-hidden bg-[var(--color-canvas)]" aria-hidden="true"></div>

        {{-- 1. Top Header Bar (3-column divided bar: Clock | Mosque Identity | Date) --}}
        <header class="tv-header col-start-1 row-start-1 relative z-10 grid min-h-0 min-w-0 grid-cols-[24%_minmax(0,1fr)_30%] items-stretch overflow-hidden bg-[var(--color-header-bg)] text-[var(--color-header-ink)]">
            <div class="tv-header-clock flex min-w-0 items-center justify-center">
                <div class="tv-header-clock-box flex items-center justify-center">
                    <div id="tvClock" class="tv-clock whitespace-nowrap font-bold leading-none tabular-nums text-[var(--color-header-ink)]" aria-live="off"><span id="tvClockHour">--</span><span class="tv-clock-colon" aria-hidden="true">:</span><span id="tvClockMinute">--</span></div>
                </div>
            </div>

            <div class="tv-header-brand flex min-w-0 items-center justify-center text-center">
                <div id="tvLogoWrap" class="tv-logo-wrap hidden shrink-0 items-center justify-center overflow-hidden bg-white">
                    <img id="tvLogoImg" src="" alt="{{ $mosque->name }}" class="max-h-full max-w-full object-contain">
                </div>
                <div class="min-w-0 text-center">
                    <h1 id="tvMosqueName" class="tv-mosque-name line-clamp-2 overflow-hidden font-bold text-[var(--color-header-ink)]">{{ $mosque->name }}</h1>
                    <p id="tvMosqueAddress" class="tv-mosque-sub truncate font-medium text-[var(--color-header-sub)]">{{ $mosque->short_address }}</p>
                    <p id="tvMosqueContact" class="tv-mosque-sub tv-mosque-contact hidden truncate font-medium text-[var(--color-header-sub)]"></p>
                </div>
            </div>

            <div class="tv-header-date flex min-w-0 items-center justify-center text-center">
                <div class="tv-header-date-box flex max-w-full min-w-0 flex-col items-center justify-center text-center">
                    <div id="tvGregorianDate" class="tv-date max-w-full truncate font-bold text-[var(--color-header-ink)]"></div>
                    <div id="tvHijriDate" class="tv-hijri max-w-full truncate font-bold text-[var(--color-header-accent)]"></div>
                </div>
            </div>
        </header>

        {{-- 2. Main Region: Full-width spacious Slide Stage --}}
        <main id="tvMain" class="tv-main col-start-1 row-start-2 relative z-5 flex min-h-0 min-w-0 flex-col overflow-hidden">
            <section class="tv-slide-stage relative flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden" aria-label="Informasi Masjid">
                @if ($isDebugSlides)
                    <div id="tvDebugHiddenBadge" class="tv-debug-hidden-badge hidden" role="status">
                        TERSEMBUNYI — hanya tampil di mode debug
                    </div>
                @endif
                <div id="tvSlideContent" class="tv-slide-content flex min-h-0 min-w-0 flex-1 flex-col justify-between overflow-hidden transition-opacity duration-400 ease-in-out"></div>

                <div class="tv-slide-footer flex min-w-0 shrink-0 items-center justify-between">
                    <div id="tvSlideCategory" class="tv-slide-category truncate font-bold">Informasi Masjid</div>
                    <div class="tv-slide-footer-meta flex shrink-0 items-center">
                        <div id="tvSlideProgressDots" class="tv-slide-dots flex items-center"></div>
                        <span id="tvSlideCounter" class="tv-slide-counter font-bold tabular-nums"></span>
                    </div>
                </div>
            </section>
        </main>

        {{-- 3. Separated 7-Card Prayer Times Dock (Imsak | Subuh | Syuruq | Dzuhur | Ashar | Maghrib | Isya) --}}
        <section class="tv-prayer-strip col-start-1 row-start-3 relative z-10 flex min-h-0 min-w-0 overflow-hidden" aria-label="Jadwal Waktu Sholat">
            <div class="sr-only" aria-live="off">
                <span id="tvNextPrayerLabel">{{ trans('masjid.tv.next_prayer', [], $displayLang) }}</span>
                <span id="tvNextPrayerName">--</span>
                <span id="tvNextPrayerCountdown">--:--:--</span>
            </div>

            <div id="tvPrayerRows" class="tv-prayer-strip-row flex h-full w-full min-w-0 items-stretch" role="list" aria-label="Jadwal waktu sholat hari ini">
                @foreach (['imsak', 'subuh', 'syuruq', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $pKey)
                    @php
                        $isObligatory = in_array($pKey, ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'], true);
                    @endphp
                    <div
                        data-prayer-row="{{ $pKey }}"
                        data-prayer-key="{{ $pKey }}"
                        role="listitem"
                        class="tv-prayer-card tv-prayer-tone-{{ $pKey }} relative isolate flex min-w-0 flex-col items-center justify-center overflow-hidden text-center transition-all duration-300"
                    >
                        <span class="tv-prayer-card-icon tv-prayer-card-bg-icon" aria-hidden="true">
                            @switch($pKey)
                                @case('imsak')
                                    <svg viewBox="0 0 24 24" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" class="tv-prayer-bg-svg">
                                        <path d="M18.5 14.5A7.5 7.5 0 0 1 9.5 5.5a7.5 7.5 0 1 0 9 9Z"/>
                                        <path d="M17 5v3M15.5 6.5h3"/>
                                    </svg>
                                    @break
                                @case('subuh')
                                    <svg viewBox="0 0 24 24" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" class="tv-prayer-bg-svg">
                                        <path d="M3 18h18"/>
                                        <path d="M7 18a5 5 0 0 1 10 0"/>
                                        <path d="M12 6v3M6.5 10.5l2 1.5M17.5 10.5l-2 1.5"/>
                                    </svg>
                                    @break
                                @case('syuruq')
                                    <svg viewBox="0 0 24 24" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" class="tv-prayer-bg-svg">
                                        <path d="M3 18h18"/>
                                        <path d="M7 18a5 5 0 0 1 10 0"/>
                                        <path d="M12 4v5M9.5 6.5 12 4l2.5 2.5"/>
                                        <path d="M5 12l1.8 1.2M19 12l-1.8 1.2"/>
                                    </svg>
                                    @break
                                @case('dzuhur')
                                    <svg viewBox="0 0 24 24" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" class="tv-prayer-bg-svg">
                                        <circle cx="12" cy="12" r="4.2"/>
                                        <path d="M12 2.5v2.5M12 19v2.5M2.5 12H5M19 12h2.5M5.3 5.3l1.8 1.8M16.9 16.9l1.8 1.8M18.7 5.3l-1.8 1.8M7.1 16.9l-1.8 1.8"/>
                                    </svg>
                                    @break
                                @case('ashar')
                                    <svg viewBox="0 0 24 24" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" class="tv-prayer-bg-svg">
                                        <path d="M3 19h18"/>
                                        <circle cx="12" cy="12.5" r="3.8"/>
                                        <path d="M12 4.5v2.2M6.2 7.2l1.6 1.5M17.8 7.2l-1.6 1.5M4.5 13h2M17.5 13h2"/>
                                    </svg>
                                    @break
                                @case('maghrib')
                                    <svg viewBox="0 0 24 24" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" class="tv-prayer-bg-svg">
                                        <path d="M3 18h18"/>
                                        <path d="M7 18a5 5 0 0 1 10 0"/>
                                        <path d="M12 9V4M9.5 7 12 9.5 14.5 7"/>
                                        <path d="M5 13l1.8 1M19 13l-1.8 1"/>
                                    </svg>
                                    @break
                                @case('isya')
                                    <svg viewBox="0 0 24 24" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" class="tv-prayer-bg-svg">
                                        <path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10Z"/>
                                        <circle cx="17" cy="6.5" r="1" fill="currentColor" stroke="none"/>
                                        <circle cx="19.5" cy="9.5" r="0.85" fill="currentColor" stroke="none"/>
                                    </svg>
                                    @break
                            @endswitch
                        </span>

                        <div class="tv-prayer-card-body relative z-10 flex h-full w-full min-w-0 flex-col items-center justify-center">
                            @if ($isObligatory)
                                <div class="tv-prayer-card-top flex items-center justify-center">
                                    <span data-prayer-status="{{ $pKey }}" class="tv-prayer-status-pill hidden whitespace-nowrap font-extrabold uppercase"></span>
                                </div>
                            @endif

                            <span class="tv-prayer-card-name whitespace-nowrap font-bold">{{ __('masjid.prayers.'.$pKey) }}</span>
                            <span data-prayer-time="{{ $pKey }}" class="tv-prayer-card-time whitespace-nowrap font-bold tabular-nums">--:--</span>

                            @if ($pKey === 'syuruq')
                                <span data-prayer-row="dhuha" class="tv-prayer-card-slot tv-prayer-card-dhuha whitespace-nowrap font-semibold tabular-nums">
                                    {{ __('masjid.prayers.dhuha') }}
                                    <span data-prayer-time="dhuha" class="tabular-nums">--:--</span>
                                    <span data-prayer-badge="dhuha" class="hidden"></span>
                                </span>
                            @elseif ($pKey === 'isya')
                                <span data-prayer-countdown="isya" class="tv-prayer-card-countdown hidden whitespace-nowrap font-bold tabular-nums"></span>
                                <span class="tv-prayer-card-slot invisible whitespace-nowrap" aria-hidden="true">--:--</span>
                            @elseif ($isObligatory)
                                <span data-prayer-countdown="{{ $pKey }}" class="tv-prayer-card-countdown hidden whitespace-nowrap font-bold tabular-nums"></span>
                                <span data-prayer-iqamah="{{ $pKey }}" class="tv-prayer-card-slot tv-prayer-card-iqamah whitespace-nowrap font-semibold tabular-nums"></span>
                            @else
                                <span class="tv-prayer-card-slot invisible whitespace-nowrap" aria-hidden="true">--:--</span>
                            @endif
                        </div>

                        <span data-prayer-badge="{{ $pKey }}" class="sr-only">{{ trans('masjid.tv.schedule_badge', [], $displayLang) }}</span>
                        <span class="tv-prayer-card-accent pointer-events-none absolute bottom-0 left-0 right-0 z-10" aria-hidden="true"></span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- 4. Stacked Bottom Bars: Running Text Ticker (with INFO badge) + Centered Quote/Hadits Bar --}}
        <div class="tv-bottom-bars col-start-1 row-start-4 relative z-10 flex min-w-0 flex-col overflow-hidden">
            <footer id="tvFooter" class="tv-footer flex h-[6dvh] min-w-0 items-center overflow-hidden bg-[var(--color-ticker-bg)] font-semibold text-[var(--color-ticker-ink)]" aria-label="Pengumuman berjalan">
                <span class="tv-ticker-badge shrink-0 font-extrabold uppercase tracking-wider" aria-hidden="true">INFO</span>
                <div id="tvTickerViewport" class="flex-1 min-w-0 overflow-hidden">
                    <div id="tvTickerTrack" class="inline-flex items-center whitespace-nowrap will-change-transform"></div>
                </div>
            </footer>

            <div id="tvQuoteBar" class="tv-quote-bar hidden h-[5.5dvh] min-w-0 items-center justify-center overflow-hidden bg-[var(--color-quote-bg)] text-center text-[var(--color-quote-ink)]" aria-label="Kutipan Islami">
                <p id="tvQuoteText" class="tv-quote-text m-0 w-full truncate font-semibold"></p>
            </div>
        </div>
    </div>

    {{-- Worship Mode & Emergency Fullscreen Overlays --}}
    <div id="tvWorshipOverlay" data-theme="{{ $activeTheme }}" data-time-mode="{{ $initialTimeMode }}" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-surface)] text-center text-[var(--color-ink-primary)] transition-opacity duration-400 ease-in-out" role="status" aria-live="polite">
        <p id="tvOverlaySubtitle" class="tv-overlay-subtitle font-bold text-[var(--color-brand-primary)]"></p>
        <h2 id="tvOverlayTitle" class="tv-mode-title font-bold"></h2>
        <div id="tvOverlayCountdown" class="tv-iqamah-countdown hidden font-bold leading-none tabular-nums text-[var(--color-brand-primary)]"></div>
        <p id="tvOverlayInstruction" class="tv-mode-instruction font-bold"></p>
        <p id="tvOverlayMeta" class="tv-overlay-meta font-bold text-[var(--color-ink-secondary)]"></p>
    </div>

    <div id="tvDimOverlay" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-dim-black)] text-center text-[var(--color-dim-ink)] transition-opacity duration-400 ease-in-out" role="status">
        <p id="tvDimClock" class="tv-dim-clock hidden font-bold leading-none tabular-nums text-[var(--color-dim-ink)]"></p>
    </div>

    <div id="tvEmergencyOverlay" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-danger-bg)] text-center text-white transition-opacity duration-400 ease-in-out" role="alert" aria-live="assertive">
        <p class="tv-overlay-emergency-badge rounded-full bg-white font-bold text-[var(--color-danger-bg)]">{{ trans('masjid.tv.emergency_banner', [], $displayLang) }}</p>
        <h2 id="tvEmergencyTitle" class="tv-mode-title font-bold"></h2>
        <p id="tvEmergencyBody" class="tv-mode-instruction tv-mode-instruction-spaced font-bold"></p>
        <p id="tvEmergencyExpiry" class="tv-overlay-emergency-expiry font-bold text-white/90"></p>
    </div>

    @if ($isDebugSlides)
        <button
            id="tvDebugToggle"
            type="button"
            class="tv-debug-toggle fixed right-3 top-3 z-[60]"
            aria-expanded="false"
            aria-controls="tvDebugPanel"
            title="Buka/tutup panel debug slide (F2)"
        >DEBUG</button>

        <aside
            id="tvDebugPanel"
            class="tv-debug-panel fixed right-3 top-14 z-[60] hidden"
            aria-label="Panel Debug Slide"
        >
            <div class="tv-debug-header">
                <span class="tv-debug-title">Debug Slide TV</span>
                <span id="tvDebugRealMode" class="tv-debug-real-mode">Mode asli: Normal</span>
            </div>

            <div class="tv-debug-field">
                <label for="tvDebugMode" class="tv-debug-label">Mode Tampilan</label>
                <select id="tvDebugMode" class="tv-debug-select">
                    <option value="NORMAL">Normal (paksa slide)</option>
                    <option value="LIVE">Live (ikut jadwal asli)</option>
                    <option value="PRE_ADHAN">Pra-Adzan</option>
                    <option value="ADHAN">Adzan</option>
                    <option value="IQAMAH">Iqamah</option>
                    <option value="SALAH_DIM">Sholat / Redup</option>
                    <option value="JUMUAH_KHUTBAH">Khutbah Jumat</option>
                    <option value="EMERGENCY">Darurat</option>
                </select>
            </div>

            <div class="tv-debug-field">
                <label for="tvDebugSlide" class="tv-debug-label">Pilih Slide</label>
                <select id="tvDebugSlide" class="tv-debug-select"></select>
            </div>

            <div class="tv-debug-controls">
                <button id="tvDebugPrev" type="button" class="tv-debug-btn" title="Slide sebelumnya (←)">◀ Prev</button>
                <button id="tvDebugPause" type="button" class="tv-debug-btn tv-debug-btn-accent" title="Jeda/lanjut rotasi (P)">Jeda</button>
                <button id="tvDebugNext" type="button" class="tv-debug-btn" title="Slide berikutnya (→)">Next ▶</button>
            </div>

            <p class="tv-debug-hint">F2 panel · ←/→ slide · P jeda</p>
        </aside>
    @endif

    <script id="tvInitialSnapshot" type="application/json">@json($initialSnapshot)</script>
@endsection

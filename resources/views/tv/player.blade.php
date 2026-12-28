@extends('layouts.tv')

@php
    $activeTheme = $initialSnapshot['display_settings']['theme'] ?? 'sky';
    if (! in_array($activeTheme, \App\Models\DisplaySetting::THEMES, true)) {
        $activeTheme = 'sky';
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
    $archImageUrl = $initialSnapshot['mosque']['arch_image_url'] ?? asset('assets/image/masjid-lama.jpg');
    $archImageUrls = $initialSnapshot['mosque']['arch_image_urls'] ?? [$archImageUrl];
    $locationLabel = $initialSnapshot['mosque']['location_label'] ?? ($mosque->short_address ?? '');
    $adabItems = $initialSnapshot['display_settings']['adab_items'] ?? \App\Models\DisplaySetting::DEFAULT_ADAB_ITEMS;
    $quotesList = $initialSnapshot['display_settings']['left_quotes'] ?? \App\Models\DisplaySetting::DEFAULT_QUOTES;
    $quoteText = $quotesList[0]['text'] ?? ($initialSnapshot['display_settings']['left_quote_text'] ?? 'Sesungguhnya, hanya dengan mengingat Allah hati menjadi tenang.');
    $quoteSource = $quotesList[0]['source'] ?? ($initialSnapshot['display_settings']['left_quote_source'] ?? 'QS. Ar-Ra’d: 28');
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
        class="tv-shell relative box-border grid w-full max-w-full overflow-hidden"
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
    >
        {{-- 1. Main 4-Column Stage Area (400fr | 500fr | 220fr | 680fr) --}}
        <div class="tv-stage-area min-h-0 min-w-0 overflow-hidden">
            <div class="tv-grid grid h-full w-full min-h-0 min-w-0">
                {{-- Column 1: Mosque Identity, Date/Clock, Saldo Kas Masjid, Quote & Live Weather --}}
                <aside class="tv-card tv-col-identity flex h-full min-h-0 min-w-0 flex-col justify-between overflow-hidden" aria-label="Identitas, Waktu, Kas, dan Cuaca">
                    <div class="tv-brand-header flex min-w-0 items-center">
                        <div id="tvLogoWrap" class="tv-logo-wrap shrink-0 flex items-center justify-center overflow-hidden">
                            <img id="tvLogoImg" src="" alt="{{ $mosque->name }}" width="96" height="96" class="tv-logo-img hidden h-full w-full max-h-full max-w-full object-contain">
                        </div>
                        <div class="tv-brand-text min-w-0 flex-1">
                            <h1 id="tvMosqueName" class="tv-mosque-name font-extrabold">{{ $mosque->name }}</h1>
                            <p id="tvMosqueContact" class="tv-mosque-contact hidden truncate font-medium"></p>
                        </div>
                    </div>

                    <div class="tv-clock-block text-center">
                        <div class="tv-date-stack flex flex-col items-center">
                            <div id="tvGregorianDate" class="tv-date truncate font-bold"></div>
                            <div class="tv-hijri-pill inline-flex max-w-full items-center justify-center">
                                <svg class="tv-hijri-icon shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M20.354 15.354A9 9 0 0 1 8.646 3.646 9.003 9.003 0 0 0 12 21a9.003 9.003 0 0 0 8.354-5.646Z"/>
                                </svg>
                                <div id="tvHijriDate" class="tv-hijri truncate font-bold"></div>
                            </div>
                        </div>
                        <div id="tvClock" class="tv-clock whitespace-nowrap font-extrabold tabular-nums" aria-live="off"><span id="tvClockHour">--</span><span class="tv-clock-colon" aria-hidden="true">:</span><span id="tvClockMinute">--</span><span id="tvClockSecond" class="tv-clock-seconds">:--</span></div>
                    </div>

                    <div id="tvCashWidget" class="tv-cash-card">
                        <div id="tvCashTitle" class="tv-cash-title font-semibold">{{ trans('masjid.tv.cash_balance_title', [], $displayLang) }}</div>
                        <div id="tvCashAmount" class="tv-cash-amount font-extrabold tabular-nums">Rp 0</div>
                        <div id="tvCashAsOf" class="tv-cash-asof font-medium"></div>
                        <div class="tv-cash-row flex items-center justify-between">
                            <span id="tvCashIncomeLabel">{{ trans('masjid.tv.cash_income_period', [], $displayLang) }}</span>
                            <b id="tvCashIncome" class="tabular-nums">+0</b>
                        </div>
                        <div class="tv-cash-row flex items-center justify-between">
                            <span id="tvCashExpenseLabel">{{ trans('masjid.tv.expense', [], $displayLang) }}</span>
                            <b id="tvCashExpense" class="tabular-nums">−0</b>
                        </div>
                    </div>

                    <div id="tvQuoteBlock" class="tv-quote-block text-center font-medium">
                        <div id="tvQuoteStage" class="tv-quote-stage flex flex-col items-center justify-center">
                            <span id="tvQuoteText">“{{ $quoteText }}”</span>
                            <b id="tvQuoteSource" class="tv-quote-source block font-bold">{{ $quoteSource }}</b>
                        </div>
                        <div id="tvQuoteDots" class="tv-quote-dots flex items-center justify-center" aria-hidden="true"></div>
                    </div>

                    <div id="tvWeatherWidget" class="tv-weather-bar flex items-center justify-between">
                        <div id="tvWeatherTemp" class="tv-weather-temp font-extrabold tabular-nums">--°C</div>
                        <div class="tv-weather-meta text-right font-medium">
                            <div id="tvWeatherCondition" class="truncate"></div>
                            <div id="tvWeatherHumidity" class="truncate"></div>
                        </div>
                    </div>
                </aside>

                {{-- Column 2: 7-Row Prayer Schedule + Countdown Box + Adab Strip --}}
                <section class="tv-col-prayer grid h-full min-h-0 min-w-0 overflow-hidden" aria-label="Jadwal Waktu Shalat">
                    {{-- 2A: Prayer Times Card (7 complete rows: Imsak, Subuh, Syuruq/Dhuha, Dzuhur, Ashar, Maghrib, Isya) --}}
                    <div class="tv-card tv-prayer-panel flex min-h-0 min-w-0 flex-col overflow-hidden">
                        <div class="tv-prayer-header shrink-0">
                            <h2 id="tvPrayerScheduleTitle" class="tv-prayer-heading font-extrabold">{{ trans('masjid.tv.prayer_schedule_title', [], $displayLang) }}</h2>
                            <p id="tvPrayerLocation" class="tv-prayer-location truncate font-medium">{{ $locationLabel }}</p>
                        </div>

                        <div id="tvPrayerRows" class="tv-prayer-rows flex flex-1 min-h-0 flex-col" role="list" aria-label="Jadwal waktu shalat hari ini">
                            @foreach (['imsak', 'subuh', 'syuruq', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $pKey)
                                @php
                                    $isObligatory = in_array($pKey, ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'], true);
                                @endphp
                                <div
                                    data-prayer-row="{{ $pKey }}"
                                    data-prayer-key="{{ $pKey }}"
                                    role="listitem"
                                    class="tv-prayer-row tv-prayer-tone-{{ $pKey }} flex min-h-0 items-center justify-between"
                                >
                                    <div class="tv-prayer-row-left flex min-w-0 flex-col justify-center">
                                        <span class="tv-prayer-row-name whitespace-nowrap font-bold">{{ trans('masjid.prayers.'.$pKey, [], $displayLang) }}</span>

                                        @if ($pKey === 'syuruq')
                                            <span data-prayer-row="dhuha" class="tv-prayer-row-sub whitespace-nowrap font-semibold tabular-nums">
                                                {{ trans('masjid.prayers.dhuha', [], $displayLang) }}
                                                <span data-prayer-time="dhuha" class="tabular-nums">--:--</span>
                                                <span data-prayer-badge="dhuha" class="hidden"></span>
                                            </span>
                                        @elseif ($isObligatory && $pKey !== 'isya')
                                            <span data-prayer-iqamah="{{ $pKey }}" class="tv-prayer-row-sub tv-prayer-row-iqamah hidden whitespace-nowrap font-semibold tabular-nums"></span>
                                        @endif
                                    </div>

                                    <div class="tv-prayer-row-right flex shrink-0 items-center">
                                        <span data-prayer-time="{{ $pKey }}" class="tv-prayer-row-time whitespace-nowrap font-extrabold tabular-nums">--:--</span>
                                    </div>

                                    @if ($isObligatory)
                                        <span data-prayer-status="{{ $pKey }}" class="sr-only"></span>
                                    @endif
                                    <span data-prayer-badge="{{ $pKey }}" class="sr-only">{{ trans('masjid.tv.schedule_badge', [], $displayLang) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 2B: Countdown Box ("Menuju azan Dzuhur" + HH:MM:SS) --}}
                    <div id="tvCountdownCard" class="tv-countdown-card flex min-h-0 min-w-0 flex-col items-center justify-center overflow-hidden text-center">
                        <div class="tv-countdown-label font-semibold">
                            <span id="tvNextPrayerLabel">{{ trans('masjid.tv.countdown_prefix', [], $displayLang) }}</span>
                            <span id="tvNextPrayerName">--</span>
                        </div>
                        <div id="tvNextPrayerCountdown" class="tv-countdown-digits font-extrabold tabular-nums">--:--:--</div>
                    </div>

                    {{-- 2C: Mosque Etiquette (Adab Masjid) Strip with Soft Icons --}}
                    <div id="tvAdabList" class="tv-adab-card grid min-h-0 min-w-0 items-center overflow-hidden" aria-label="Adab di masjid">
                        @foreach (array_slice($adabItems, 0, 4) as $adab)
                            <div class="tv-adab-item flex flex-col items-center justify-center text-center">
                                <span class="tv-adab-icon inline-flex items-center justify-center shrink-0" aria-hidden="true"></span>
                                <span class="tv-adab-label font-semibold">{{ $adab }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>

                {{-- Column 3: Islamic Arch Mosque Photo Strip (Panoramic Pan + Sliding Carousel) --}}
                <div id="tvArchStage" class="tv-col-arch relative h-full min-h-0 min-w-0 overflow-hidden" aria-hidden="true">
                    <div id="tvArchTrack" class="tv-arch-track relative h-full w-full overflow-hidden">
                        <div class="tv-arch-slide is-active" data-arch-slide="0">
                            <img
                                id="tvArchImg"
                                src="{{ $archImageUrls[0] ?? $archImageUrl }}"
                                data-default-arch-url="{{ asset('assets/image/masjid-lama.jpg') }}"
                                alt="{{ $mosque->name }}"
                                class="tv-arch-img"
                            >
                        </div>
                    </div>
                    <div class="tv-arch-vignette pointer-events-none" aria-hidden="true"></div>
                    <div id="tvArchDots" class="tv-arch-dots flex items-center justify-center" aria-hidden="true"></div>
                </div>

                {{-- Column 4: Right Panel ("Informasi masjid" — Mode Informasi & Mode Poster 3:4) --}}
                <main id="tvMain" class="tv-card tv-col-info flex h-full min-h-0 min-w-0 flex-col overflow-hidden" aria-label="Informasi Masjid">
                    <div class="tv-info-header flex shrink-0 items-center justify-between">
                        <h2 id="tvInfoHeaderTitle" class="tv-info-header-title font-extrabold">{{ trans('masjid.tv.info_panel_title', [], $displayLang) }}</h2>
                        <div id="tvSlideDots" class="tv-slide-dots flex items-center" aria-hidden="true"></div>
                    </div>

                    <section id="tvSlideStage" class="tv-slide-stage relative flex flex-1 min-h-0 min-w-0 flex-col overflow-hidden">
                        @if ($isDebugSlides)
                            <div id="tvDebugHiddenBadge" class="tv-debug-hidden-badge hidden" role="status">
                                TERSEMBUNYI — hanya tampil di mode debug
                            </div>
                        @endif
                        <div id="tvSlideContent" class="tv-slide-content flex flex-1 min-h-0 min-w-0 flex-col overflow-hidden"></div>
                    </section>
                </main>
            </div>
        </div>

        {{-- 2. Bottom Bar: Info Terkini Badge + Running Text Ticker --}}
        <footer id="tvFooter" class="tv-footer flex min-w-0 items-center overflow-hidden" aria-label="Pengumuman berjalan">
            <span id="tvTickerBadge" class="tv-ticker-badge shrink-0 font-extrabold whitespace-nowrap">{{ trans('masjid.tv.ticker_badge', [], $displayLang) }}</span>
            <div id="tvTickerViewport" class="flex-1 min-w-0 overflow-hidden">
                <div id="tvTickerTrack" class="tv-ticker-track inline-flex items-center whitespace-nowrap will-change-transform"></div>
            </div>
        </footer>
    </div>

    {{-- Worship Mode & Emergency Fullscreen Overlays --}}
    <div id="tvWorshipOverlay" data-theme="{{ $activeTheme }}" data-time-mode="{{ $initialTimeMode }}" class="tv-overlay tv-worship-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center text-center transition-opacity duration-400 ease-in-out" role="status" aria-live="polite">
        <div class="tv-worship-card flex flex-col items-center justify-center text-center">
            <p id="tvOverlaySubtitle" class="tv-overlay-subtitle font-extrabold"></p>
            <h2 id="tvOverlayTitle" class="tv-mode-title font-extrabold"></h2>
            <div id="tvOverlayCountdown" class="tv-iqamah-countdown hidden font-extrabold leading-none tabular-nums"></div>
            <p id="tvOverlayInstruction" class="tv-mode-instruction font-semibold"></p>
            <p id="tvOverlayMeta" class="tv-overlay-meta font-semibold"></p>
            <button id="tvAdhanAudioHint" type="button" class="tv-adhan-audio-hint hidden">
                Klik untuk mengaktifkan bunyi penanda 10 detik sebelum Adzan ("tit tit" 10 detik)
            </button>
        </div>
    </div>

    <div id="tvDimOverlay" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-dim-black)] text-center text-[var(--color-dim-ink)] transition-opacity duration-400 ease-in-out" role="status">
        <p id="tvDimClock" class="tv-dim-clock hidden font-bold leading-none tabular-nums text-[var(--color-dim-ink)]"></p>
    </div>

    <div id="tvEmergencyOverlay" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-danger-bg)] text-center text-white transition-opacity duration-400 ease-in-out" role="alert" aria-live="assertive">
        <p class="tv-overlay-emergency-badge rounded-full bg-white font-extrabold text-[var(--color-danger-bg)]">{{ trans('masjid.tv.emergency_banner', [], $displayLang) }}</p>
        <h2 id="tvEmergencyTitle" class="tv-mode-title font-extrabold"></h2>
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

            <button id="tvDebugAudioTest" type="button" class="tv-debug-btn tv-debug-btn-accent tv-debug-btn-full">
                Tes Bunyi Pra-Adzan (10 dtk)
            </button>

            <p class="tv-debug-hint">F2 panel · ←/→ slide · P jeda</p>
        </aside>
    @endif

    <script id="tvInitialSnapshot" type="application/json">@json($initialSnapshot)</script>
@endsection

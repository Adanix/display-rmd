@extends('layouts.tv')

@section('title', $mosque->name.' — Layar Informasi Masjid')
@section('body_class', ($initialSnapshot['display_settings']['hide_cursor_kiosk'] ?? true) ? 'tv-kiosk-cursor-hidden' : '')

@section('content')
    <div class="tv-portrait-notice" role="status">
        <h1 class="text-2xl font-bold">{{ $mosque->name }}</h1>
        <p class="text-lg">Layar TV masjid dirancang untuk orientasi lanskap 16:9 (1920×1080 atau 3840×2160). Putar orientasi layar ke lanskap.</p>
    </div>

    <div
        id="tvPlayerRoot"
        class="tv-shell relative box-border grid h-dvh w-full max-w-full grid-cols-[minmax(0,1fr)] grid-rows-[15dvh_minmax(0,1fr)_15.5dvh_auto] gap-0 overflow-hidden bg-[var(--color-canvas)] p-0"
        data-mode="{{ $displayMode ?? 'paired' }}"
        data-version-url="{{ route('display.version') }}"
        data-bootstrap-url="{{ ($displayMode ?? 'paired') === 'public' ? route('display.snapshot') : route('tv.api.bootstrap') }}"
        data-snapshot-url="{{ ($displayMode ?? 'paired') === 'public' ? route('display.snapshot') : route('tv.api.snapshot') }}"
        data-heartbeat-url="{{ ($displayMode ?? 'paired') === 'public' ? '' : route('tv.api.heartbeat') }}"
        data-ack-url="{{ ($displayMode ?? 'paired') === 'public' ? '' : route('tv.api.acknowledgements') }}"
        data-diagnostics-url="{{ ($displayMode ?? 'paired') === 'public' ? '' : route('tv.diagnostics') }}"
        data-pair-url="{{ ($displayMode ?? 'paired') === 'public' ? '' : route('tv.pair') }}"
        data-app-version="{{ config('masjid.app_version', '1.0.0') }}"
    >
        {{-- Full-bleed Stage Backdrop (visible behind header/prayer outer corners & gallery slides) --}}
        <div id="tvStageBackdrop" class="tv-stage-backdrop col-start-1 row-start-1 row-span-3 relative z-0 flex min-h-0 min-w-0 items-center justify-center overflow-hidden bg-[var(--color-canvas)]" aria-hidden="true"></div>

        {{-- 1. Top Header Bar (3-column divided bar: Clock | Mosque Identity | Date) --}}
        <header class="tv-header col-start-1 row-start-1 relative z-10 grid min-h-0 min-w-0 grid-cols-[22.5%_minmax(0,1fr)_28.5%] items-stretch overflow-hidden bg-[var(--color-surface)]">
            <div class="tv-header-clock flex min-w-0 items-center justify-center">
                <div id="tvClock" class="tv-clock whitespace-nowrap font-bold leading-none tabular-nums text-[var(--color-ink-primary)]" aria-live="off">--:--</div>
            </div>

            <div class="tv-header-brand flex min-w-0 items-center justify-center text-center">
                <div id="tvLogoWrap" class="tv-logo-wrap hidden shrink-0 items-center justify-center overflow-hidden bg-white">
                    <img id="tvLogoImg" src="" alt="{{ $mosque->name }}" class="max-h-full max-w-full object-contain">
                </div>
                <div class="min-w-0 text-center">
                    <h1 id="tvMosqueName" class="tv-mosque-name line-clamp-2 overflow-hidden font-bold text-[var(--color-ink-primary)]">{{ $mosque->name }}</h1>
                    <p id="tvMosqueAddress" class="tv-mosque-sub truncate font-medium text-[var(--color-ink-secondary)]">{{ $mosque->short_address }}</p>
                    <p id="tvMosqueContact" class="tv-mosque-sub tv-mosque-contact hidden truncate font-medium text-[var(--color-ink-secondary)]"></p>
                </div>
            </div>

            <div class="tv-header-date flex min-w-0 flex-col items-center justify-center text-center">
                <div id="tvGregorianDate" class="tv-date max-w-full truncate font-bold text-[var(--color-ink-primary)]"></div>
                <div id="tvHijriDate" class="tv-hijri max-w-full truncate font-bold text-[var(--color-brand-primary)]"></div>
            </div>
        </header>

        {{-- 2. Main Region: Full-width spacious Slide Stage with floating countdown --}}
        <main id="tvMain" class="tv-main col-start-1 row-start-2 relative z-5 flex min-h-0 min-w-0 flex-col overflow-hidden">
            <div id="tvCountdownBadge" class="tv-countdown-badge absolute z-15 hidden whitespace-nowrap rounded-full bg-[var(--color-surface-subtle)] font-bold text-[var(--color-ink-primary)]" aria-live="off"></div>

            <section class="tv-slide-stage relative flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden bg-transparent" aria-label="Informasi Masjid">
                <div id="tvSlideContent" class="tv-slide-content flex min-h-0 min-w-0 flex-1 flex-col justify-between overflow-hidden transition-opacity duration-400 ease-in-out"></div>

                <div class="tv-slide-footer flex min-w-0 shrink-0 items-center justify-between">
                    <div id="tvSlideCategory" class="tv-slide-category truncate font-bold text-[var(--color-ink-secondary)]">Informasi Masjid</div>
                    <div class="tv-slide-footer-meta flex shrink-0 items-center">
                        <div id="tvSlideProgressDots" class="tv-slide-dots flex items-center"></div>
                        <span id="tvSlideCounter" class="tv-slide-counter font-bold tabular-nums text-[var(--color-ink-primary)]"></span>
                    </div>
                </div>
            </section>
        </main>

        {{-- 3. Unified 7-Column Prayer Times Strip (Imsak | Subuh | Syuruq | Dzuhur | Ashar | Maghrib | Isya) --}}
        <section class="tv-prayer-strip col-start-1 row-start-3 relative z-10 flex min-h-0 min-w-0 overflow-hidden bg-[var(--color-surface)]" aria-label="Jadwal Waktu Sholat">
            <div class="sr-only" aria-live="off">
                <span id="tvNextPrayerLabel">{{ trans('masjid.tv.next_prayer', [], $initialSnapshot['display_settings']['display_language'] ?? 'id') }}</span>
                <span id="tvNextPrayerName">--</span>
                <span id="tvNextPrayerCountdown">--:--:--</span>
            </div>

            <div id="tvPrayerRows" class="tv-prayer-grid-7 grid h-full w-full min-w-0 grid-cols-7 gap-0" role="list" aria-label="Jadwal waktu sholat hari ini">
                @foreach (['imsak', 'subuh', 'syuruq', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $pKey)
                    @php
                        $isObligatory = in_array($pKey, ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'], true);
                    @endphp
                    <div
                        data-prayer-row="{{ $pKey }}"
                        role="listitem"
                        class="tv-prayer-card relative flex min-w-0 flex-col items-center justify-center bg-[var(--color-surface)] text-center text-[var(--color-ink-primary)] transition-colors duration-250"
                    >
                        <span class="tv-prayer-card-name whitespace-nowrap font-bold">{{ __('masjid.prayers.'.$pKey) }}</span>
                        <span data-prayer-time="{{ $pKey }}" class="tv-prayer-card-time whitespace-nowrap font-bold tabular-nums">--:--</span>

                        @if ($pKey === 'syuruq')
                            <span data-prayer-row="dhuha" class="tv-prayer-card-slot tv-prayer-card-dhuha whitespace-nowrap font-semibold tabular-nums text-[var(--color-ink-secondary)]">
                                {{ __('masjid.prayers.dhuha') }}
                                <span data-prayer-time="dhuha" class="tabular-nums">--:--</span>
                                <span data-prayer-badge="dhuha" class="hidden"></span>
                            </span>
                        @elseif ($isObligatory)
                            <span data-prayer-countdown="{{ $pKey }}" class="tv-prayer-card-slot tv-prayer-card-countdown invisible whitespace-nowrap font-bold tabular-nums">--:--:--</span>
                        @else
                            <span class="tv-prayer-card-slot invisible whitespace-nowrap" aria-hidden="true">--:--:--</span>
                        @endif

                        <span data-prayer-badge="{{ $pKey }}" class="sr-only">{{ trans('masjid.tv.schedule_badge', [], $initialSnapshot['display_settings']['display_language'] ?? 'id') }}</span>
                        <span class="tv-prayer-card-accent pointer-events-none absolute bottom-0 left-[6%] right-[6%] bg-[var(--color-accent-steel)]" aria-hidden="true"></span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- 4. Stacked Bottom Bars: Running Text Ticker + Centered Quote/Hadits Bar --}}
        <div class="tv-bottom-bars col-start-1 row-start-4 relative z-10 flex min-w-0 flex-col overflow-hidden">
            <footer id="tvFooter" class="tv-footer flex h-[7dvh] min-w-0 items-center overflow-hidden bg-[var(--color-brand-deep)] font-semibold text-[var(--color-ink-primary)]" aria-label="Pengumuman berjalan">
                <div id="tvTickerViewport" class="w-full min-w-0 overflow-hidden">
                    <div id="tvTickerTrack" class="inline-flex items-center whitespace-nowrap will-change-transform"></div>
                </div>
            </footer>

            <div id="tvQuoteBar" class="tv-quote-bar hidden h-[7dvh] min-w-0 items-center justify-center overflow-hidden bg-[var(--color-surface-subtle)] text-center text-[var(--color-ink-primary)]" aria-label="Kutipan Islami">
                <p id="tvQuoteText" class="tv-quote-text m-0 w-full truncate font-semibold"></p>
            </div>
        </div>
    </div>

    {{-- Worship Mode & Emergency Fullscreen Overlays --}}
    <div id="tvWorshipOverlay" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-surface)] text-center text-[var(--color-ink-primary)] transition-opacity duration-400 ease-in-out" role="status" aria-live="polite">
        <p id="tvOverlaySubtitle" class="tv-overlay-subtitle font-bold text-[var(--color-brand-primary)]"></p>
        <h2 id="tvOverlayTitle" class="tv-mode-title font-bold"></h2>
        <div id="tvOverlayCountdown" class="tv-iqamah-countdown hidden font-bold leading-none tabular-nums"></div>
        <p id="tvOverlayInstruction" class="tv-mode-instruction font-bold"></p>
        <p id="tvOverlayMeta" class="tv-overlay-meta font-bold text-[var(--color-ink-secondary)]"></p>
    </div>

    <div id="tvDimOverlay" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-dim-black)] text-center text-[var(--color-dim-ink)] transition-opacity duration-400 ease-in-out" role="status">
        <p id="tvDimClock" class="tv-dim-clock hidden font-bold leading-none tabular-nums text-[var(--color-dim-ink)]"></p>
    </div>

    <div id="tvEmergencyOverlay" class="tv-overlay fixed inset-0 z-50 hidden flex-col items-center justify-center bg-[var(--color-danger-bg)] text-center text-white transition-opacity duration-400 ease-in-out" role="alert" aria-live="assertive">
        <p class="tv-overlay-emergency-badge rounded-full bg-white font-bold text-[var(--color-danger-bg)]">{{ trans('masjid.tv.emergency_banner', [], $initialSnapshot['display_settings']['display_language'] ?? 'id') }}</p>
        <h2 id="tvEmergencyTitle" class="tv-mode-title font-bold"></h2>
        <p id="tvEmergencyBody" class="tv-mode-instruction tv-mode-instruction-spaced font-bold"></p>
        <p id="tvEmergencyExpiry" class="tv-overlay-emergency-expiry font-bold text-white/90"></p>
    </div>

    <script id="tvInitialSnapshot" type="application/json">@json($initialSnapshot)</script>
@endsection

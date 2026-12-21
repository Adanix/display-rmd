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
        class="tv-shell"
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
        {{-- 1. Header (10–12% viewport height) --}}
        <header class="tv-header">
            <div class="flex items-center gap-4 min-w-0">
                <div id="tvLogoWrap" class="hidden w-16 h-16 rounded-xl overflow-hidden border border-[var(--color-border-subtle)] bg-white shrink-0 items-center justify-center p-1">
                    <img id="tvLogoImg" src="" alt="{{ $mosque->name }}" class="max-w-full max-h-full object-contain">
                </div>
                <div class="min-w-0">
                    <h1 id="tvMosqueName" class="tv-mosque-name">{{ $mosque->name }}</h1>
                    <p id="tvMosqueAddress" class="tv-mosque-sub truncate">{{ $mosque->short_address }}</p>
                    <p id="tvMosqueContact" class="tv-mosque-sub hidden"></p>
                </div>
            </div>

            <div class="text-right shrink-0 space-y-0.5">
                <div id="tvClock" class="tv-clock" aria-live="off">--:--:--</div>
                <div id="tvGregorianDate" class="tv-date"></div>
                <div id="tvHijriDate" class="tv-hijri"></div>
            </div>
        </header>

        {{-- 2. Main Region: Full-width spacious Slide Stage --}}
        <main class="tv-main">
            <section class="tv-slide-stage" aria-label="Informasi Masjid">
                <div id="tvSlideContent" class="tv-slide-content"></div>

                <div class="tv-slide-footer">
                    <div id="tvSlideCategory" class="tv-slide-category">Informasi Masjid</div>
                    <div class="flex items-center gap-4">
                        <div id="tvSlideProgressDots" class="flex items-center gap-2"></div>
                        <span id="tvSlideCounter" class="tv-slide-counter"></span>
                    </div>
                </div>
            </section>
        </main>

        {{-- 3. Elderly-Friendly Horizontal Prayer Strip (5 Obligatory Cards + 3 Supplementary Times) --}}
        <section class="tv-prayer-strip" aria-label="Jadwal Waktu Sholat">
            <div class="tv-prayer-strip-meta">
                <div class="tv-supp-list" role="list" aria-label="Waktu pelengkap">
                    @foreach (['imsak', 'syuruq', 'dhuha'] as $pKey)
                        <div data-prayer-row="{{ $pKey }}" role="listitem" class="tv-supp-chip">
                            <span class="tv-supp-name">{{ __('masjid.prayers.'.$pKey) }}</span>
                            <span data-prayer-time="{{ $pKey }}" class="tv-supp-time">--:--</span>
                            <span data-prayer-badge="{{ $pKey }}" class="hidden"></span>
                        </div>
                    @endforeach
                </div>

                <div class="tv-next-pill" aria-live="off">
                    <span id="tvNextPrayerLabel" class="tv-next-pill-label">{{ trans('masjid.tv.next_prayer', [], $initialSnapshot['display_settings']['display_language'] ?? 'id') }}</span>
                    <span id="tvNextPrayerName" class="tv-next-pill-name">--</span>
                    <span class="tv-next-pill-sep" aria-hidden="true">·</span>
                    <span id="tvNextPrayerCountdown" class="tv-next-pill-countdown">--:--:--</span>
                </div>
            </div>

            <div id="tvPrayerRows" class="tv-prayer-grid-5" role="list" aria-label="Lima waktu sholat wajib">
                @foreach (['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $pKey)
                    <div
                        data-prayer-row="{{ $pKey }}"
                        role="listitem"
                        class="tv-prayer-card"
                    >
                        <span class="tv-prayer-card-name">{{ __('masjid.prayers.'.$pKey) }}</span>
                        <span data-prayer-time="{{ $pKey }}" class="tv-prayer-card-time">--:--</span>
                        <span data-prayer-badge="{{ $pKey }}" class="tv-prayer-card-badge invisible">{{ trans('masjid.tv.schedule_badge', [], $initialSnapshot['display_settings']['display_language'] ?? 'id') }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- 4. Footer Running Text Ribbon --}}
        <footer id="tvFooter" class="tv-footer" aria-label="Pengumuman berjalan">
            <div id="tvTickerViewport" class="w-full overflow-hidden">
                <div id="tvTickerTrack" class="tv-ticker-track"></div>
            </div>
        </footer>
    </div>

    {{-- Worship Mode & Emergency Fullscreen Overlays --}}
    <div id="tvWorshipOverlay" class="tv-overlay tv-overlay-worship hidden" role="status" aria-live="polite">
        <p id="tvOverlaySubtitle" class="text-2xl sm:text-3xl font-bold text-[var(--color-brand-primary)] mb-3"></p>
        <h2 id="tvOverlayTitle" class="tv-mode-title mb-5"></h2>
        <div id="tvOverlayCountdown" class="tv-iqamah-countdown mb-6 hidden"></div>
        <p id="tvOverlayInstruction" class="tv-mode-instruction"></p>
        <p id="tvOverlayMeta" class="mt-8 text-xl font-bold text-[var(--color-ink-secondary)]"></p>
    </div>

    <div id="tvDimOverlay" class="tv-overlay tv-overlay-dim hidden" role="status">
        <p id="tvDimClock" class="text-5xl font-bold tabular-nums text-[var(--color-dim-ink)] hidden"></p>
    </div>

    <div id="tvEmergencyOverlay" class="tv-overlay tv-overlay-emergency hidden" role="alert" aria-live="assertive">
        <p class="px-5 py-2 rounded-full bg-white text-[var(--color-danger-bg)] font-bold text-xl mb-5">{{ trans('masjid.tv.emergency_banner', [], $initialSnapshot['display_settings']['display_language'] ?? 'id') }}</p>
        <h2 id="tvEmergencyTitle" class="tv-mode-title mb-5"></h2>
        <p id="tvEmergencyBody" class="tv-mode-instruction mb-8"></p>
        <p id="tvEmergencyExpiry" class="text-xl font-bold text-white/90"></p>
    </div>

    <script id="tvInitialSnapshot" type="application/json">@json($initialSnapshot)</script>
@endsection

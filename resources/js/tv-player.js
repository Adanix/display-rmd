import {
    hasPlayedAudioKey,
    loadLatestSnapshot,
    markAudioKeyPlayed,
    precacheMediaUrls,
    saveSnapshot,
} from './modules/media-cache.js';
import {
    addMinutesToTimeString,
    formatCountdown,
    formatCountdownWords,
    getLocalMinutesOfDay,
    MonotonicClock,
    parseTimeMinutes,
    resolveClientPrayerState,
    resolveTimeMode,
} from './modules/prayer-state-machine.js';
import { SnapshotClient } from './modules/snapshot-client.js';

const PRAYER_NAMES_ID = {
    imsak: 'Imsak',
    subuh: 'Subuh',
    syuruq: 'Syuruq',
    dhuha: 'Dhuha',
    dzuhur: 'Dzuhur',
    ashar: 'Ashar',
    maghrib: 'Maghrib',
    isya: 'Isya',
    jumuah: 'Jumat',
};

const DEFAULT_SLIDE_LABELS_ID = {
    friday_schedule: 'Jadwal Sholat Jumat',
    finance_balance: 'Rekap Saldo',
    finance_summary: 'Laporan Keuangan',
    kultum_malam_ahad: 'Kultum Malam Ahad',
    kultum_jumat_pagi: 'Kultum Jumat Pagi',
    phbi_countdown: 'Menuju Hari Besar Islam',
    gallery: 'Poster 16:9 & Galeri',
    event: 'Kegiatan & Kajian',
    announcement: 'Pengumuman & Layanan',
    lelayu: 'Lelayu / Berita Duka',
    education: 'Edukasi Islam',
    donation_instruction: 'Infak & Donasi',
    ramadan_tarawih: 'Penceramah Tarawih Ramadhan',
    ramadan_kuliah_subuh: 'Kuliah Subuh Ramadhan',
    ramadan_buka_bersama: 'Buka Bersama Jumat Ramadhan',
    ramadan_activity: 'Kegiatan Ramadhan',
    ramadan_finance: 'Penerimaan Ramadhan',
    serambi_booking: 'Informasi Serambi Masjid',
    qurban: 'Informasi Qurban',
};

const ALLOWED_THEMES = new Set(['navy', 'paper', 'nusantara', 'walnut']);

const DEBUG_MODE_STORAGE_KEY = 'mdis_tv_debug_mode';
const DEBUG_SIM_MODES = new Set([
    'NORMAL',
    'LIVE',
    'PRE_ADHAN',
    'ADHAN',
    'IQAMAH',
    'SALAH_DIM',
    'JUMUAH_KHUTBAH',
    'EMERGENCY',
]);
const DEBUG_MODE_LABELS_ID = {
    NORMAL: 'Normal',
    LIVE: 'Live',
    PRE_ADHAN: 'Pra-Adzan',
    ADHAN: 'Adzan',
    IQAMAH: 'Iqamah',
    SALAH_DIM: 'Sholat / Redup',
    JUMUAH_KHUTBAH: 'Khutbah Jumat',
    JUMUAH_DIM: 'Sholat Jumat / Redup',
    EMERGENCY: 'Darurat',
};

const DEFAULT_TV_LABELS_ID = {
    next_prayer: 'Sholat Berikutnya',
    current_badge: 'SEKARANG',
    next_badge: 'BERIKUTNYA',
    towards: 'Menuju',
    hours_short: 'jam',
    minutes_short: 'menit',
    remaining_suffix: 'lagi',
    iqamah_label: 'Iqamah',
    passed_badge: 'Selesai',
    schedule_badge: 'Jadwal',
    finished_today: 'Selesai hari ini',
    schedule_unavailable: 'Jadwal belum tersedia',
    mosque_identity: 'Identitas Masjid',
    friday_khatib: 'Imam & Khatib',
    friday_imam: 'Imam',
    friday_muadzin: 'Muadzin',
    friday_bilal: 'Bilal',
    friday_theme: 'Tema Khutbah',
    friday_upcoming: 'Jadwal Jumat Berikutnya',
    date_col: 'Tanggal',
    description_col: 'Keterangan',
    amount_col: 'Jumlah',
    total_col: 'Total',
    speaker_col: 'Penceramah',
    latest_5_note: '5 Transaksi Terbaru',
    no_entries: 'Belum ada transaksi diposting',
    income: 'Pemasukan',
    expense: 'Pengeluaran',
    closing_balance: 'Saldo Akhir',
    total_income_label: 'Total Pemasukan',
    total_expense_label: 'Total Pengeluaran',
    current_year_badge: 'Tahun Ini',
    current_month_badge: 'Bulan Ini',
    previous_year_label: 'Tahun Kemarin',
    annual_year_prefix: 'Tahun',
    annual_comparison_title: 'Perbandingan Tahun Sebelumnya',
    received_cows: 'Jumlah Sapi Diterima',
    cows_unit: 'Ekor',
    target_label: 'Target',
    slaughter_label: 'Penyembelihan',
    distribution_label: 'Distribusi',
    phbi_label: 'Peringatan Hari Besar Islam',
    today: 'Hari Ini',
    days_remaining: 'Hari Lagi',
    time_label: 'Waktu',
    location_label: 'Lokasi',
    contact_label: 'Kontak',
    grade_label: 'Derajat',
    account_holder_prefix: 'a.n.',
    pre_adhan_subtitle: 'Persiapan Sholat Berjamaah',
    pre_adhan_title_prefix: 'Waktu sholat',
    pre_adhan_title_suffix: 'sebentar lagi',
    pre_adhan_instruction: 'Segera berwudhu dan menempati shaf terdepan.',
    adhan_subtitle: 'Telah Masuk Waktu Sholat',
    adhan_title_prefix: 'Waktu Adzan',
    adhan_instruction: 'Mari menjawab seruan adzan dan bersiap sholat berjamaah.',
    iqamah_subtitle_prefix: 'Menuju Iqamah —',
    iqamah_instruction: 'Luruskan dan rapatkan shaf. Matikan atau senyapkan HP.',
    khutbah_subtitle: 'Khutbah Jumat',
    khutbah_title: 'Sholat Jumat Sedang Berlangsung',
    khutbah_instruction: 'Mohon diam dan dengarkan khutbah.',
    emergency_banner: 'PERINGATAN KESELAMATAN DARURAT',
    active_until: 'Aktif hingga',
    khutbah_short: 'Khutbah',
    tarawih_speaker: 'Penceramah Tarawih',
    tarawih_tonight: 'Malam Ini',
    tarawih_next: 'Malam Berikutnya',
    tarawih_upcoming: 'Jadwal Malam Berikutnya',
    ramadan_night_prefix: 'Malam ke-',
    ramadan_nights_unit: 'Malam',
    ramadan_day_suffix: 'Ramadhan',
    kuliah_subuh_speaker: 'Penceramah Kuliah Subuh',
    kuliah_subuh_mc: 'Petugas MC Subuh',
    kuliah_subuh_today: 'Pagi Ini',
    kuliah_subuh_next: 'Hari Berikutnya',
    kuliah_subuh_upcoming: 'Jadwal Hari Berikutnya',
    buka_bersama_speaker: 'Penceramah / Pengisi',
    buka_bersama_mc: 'Petugas MC',
    buka_bersama_today: 'Jumat Ini',
    buka_bersama_next: 'Jumat Berikutnya',
    buka_bersama_upcoming: 'Jadwal Jumat Berikutnya',
    friday_index_prefix: 'Jumat ke-',
    every_friday_ramadan: 'Setiap Jumat Sore Ramadhan',
    serambi_ongoing: 'Sedang Berlangsung',
    serambi_today: 'Hari Ini',
    serambi_scheduled: 'Terjadwal',
    serambi_organizer: 'Penyelenggara',
    serambi_contact: 'Kontak / WA',
    serambi_area: 'Area',
    serambi_upcoming: 'Jadwal Serambi Berikutnya',
    serambi_booked_badge: 'Jadwal Terbooking',
};

function escapeHtml(val) {
    return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formatIsoDateForLocale(isoDate, localeTag) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(String(isoDate))) {
        return String(isoDate ?? '');
    }
    try {
        const [y, m, d] = String(isoDate).split('-').map(Number);
        const dt = new Date(Date.UTC(y, m - 1, d, 12, 0, 0));
        return new Intl.DateTimeFormat(localeTag, {
            timeZone: 'UTC',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(dt);
    } catch {
        return String(isoDate);
    }
}

function formatShortDateForLocale(isoDate, localeTag) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(String(isoDate))) {
        return String(isoDate ?? '');
    }
    try {
        const [y, m, d] = String(isoDate).split('-').map(Number);
        const dt = new Date(Date.UTC(y, m - 1, d, 12, 0, 0));
        return new Intl.DateTimeFormat(localeTag, {
            timeZone: 'UTC',
            day: '2-digit',
            month: 'short',
        }).format(dt);
    } catch {
        return String(isoDate);
    }
}

function normalizeIndonesianWeekday(formatted, localeTag) {
    if (String(localeTag || '').toLowerCase().startsWith('id')) {
        return String(formatted ?? '').replace(/\bMinggu\b/g, 'Ahad');
    }
    return String(formatted ?? '');
}

function sanitizeHijriDateText(raw) {
    return String(raw ?? '')
        .replace(/\s*\bKHGT\b\s*/gi, ' ')
        .replace(/\s{2,}/g, ' ')
        .trim();
}

function formatDayDateForLocale(isoDate, localeTag) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(String(isoDate))) {
        return String(isoDate ?? '');
    }
    try {
        const [y, m, d] = String(isoDate).split('-').map(Number);
        const dt = new Date(Date.UTC(y, m - 1, d, 12, 0, 0));
        const formatted = new Intl.DateTimeFormat(localeTag, {
            timeZone: 'UTC',
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(dt);
        return normalizeIndonesianWeekday(formatted, localeTag);
    } catch {
        return String(isoDate);
    }
}

function getLocalIsoDate(nowMs, timezone) {
    try {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: timezone || 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(new Date(nowMs));
        const y = parts.find((p) => p.type === 'year')?.value;
        const m = parts.find((p) => p.type === 'month')?.value;
        const d = parts.find((p) => p.type === 'day')?.value;
        if (y && m && d) {
            return `${y}-${m}-${d}`;
        }
    } catch {
        // fallback below
    }
    return new Date(nowMs).toISOString().slice(0, 10);
}

async function initTvPlayer() {
    const root = document.getElementById('tvPlayerRoot');
    const initialEl = document.getElementById('tvInitialSnapshot');
    if (!root || !initialEl) {
        return;
    }

    let snapshot = null;
    try {
        snapshot = JSON.parse(initialEl.textContent || 'null');
    } catch {
        snapshot = await loadLatestSnapshot();
    }

    if (!snapshot) {
        return;
    }

    const isPreviewMode = root.dataset.mode === 'preview';
    const isDebugMode = !isPreviewMode && root.dataset.debugSlides === '1';
    const isSimEnabled = isPreviewMode || isDebugMode;
    const isPublicMode = root.dataset.mode === 'public' || isPreviewMode;
    const versionUrl = isPreviewMode ? '' : (root.dataset.versionUrl || '');

    const readSavedDebugMode = () => {
        try {
            const saved = window.localStorage.getItem(DEBUG_MODE_STORAGE_KEY);
            if (saved && DEBUG_SIM_MODES.has(saved)) {
                return saved;
            }
        } catch {
            // Ignore storage access errors in restricted browsers
        }
        return 'NORMAL';
    };

    const saveDebugMode = (mode) => {
        try {
            window.localStorage.setItem(DEBUG_MODE_STORAGE_KEY, mode);
        } catch {
            // Ignore storage access errors in restricted browsers
        }
    };

    if (!isPreviewMode) {
        await saveSnapshot(snapshot);
    }

    const client = new SnapshotClient({
        snapshotUrl: root.dataset.snapshotUrl,
        heartbeatUrl: root.dataset.heartbeatUrl,
        ackUrl: root.dataset.ackUrl,
        pairUrl: root.dataset.pairUrl,
        appVersion: root.dataset.appVersion,
        isPublicMode,
    });

    const clock = new MonotonicClock(snapshot.server_now);
    let currentSlideIdx = 0;
    let lastSkipNonce = Number(snapshot.display_settings?.skip_nonce ?? 0);
    let lastChecksum = String(snapshot.checksum ?? '');
    let lastEmergencyKey = snapshot.emergency_override ? `${snapshot.emergency_override.id}` : '';
    let lastLocalDate = String(snapshot.prayer_schedule?.local_date ?? '');
    let lastDebugPlaylistSig = isDebugMode
        ? JSON.stringify((snapshot.playlist || []).map((s) => `${s.slide_key}:${s.debug_hidden ? 1 : 0}`))
        : '';
    let isFetchingSnapshot = false;
    let slideTimer = null;
    let lastMode = 'NORMAL';
    let lastRealMode = 'NORMAL';
    let lastRealPrayer = null;
    let previewSimMode = isDebugMode ? readSavedDebugMode() : 'LIVE';
    let previewAutoPlay = true;
    let previewSimStartMs = performance.now();
    let lastDebugOptionsSig = '';
    let tickerOffset = 0;
    let tickerStaticIdx = 0;
    let lastTickerSwapMs = performance.now();
    let lastTickerFrameMs = null;
    let tickerPauseUntilMs = 0;
    let currentFormattedClock = '--:--';
    let lastActiveSlideSignature = '';

    const els = {
        stageBackdrop: document.getElementById('tvStageBackdrop'),
        main: document.getElementById('tvMain'),
        headerBrand: document.querySelector('.tv-header-brand'),
        logoWrap: document.getElementById('tvLogoWrap'),
        logoImg: document.getElementById('tvLogoImg'),
        mosqueName: document.getElementById('tvMosqueName'),
        mosqueAddress: document.getElementById('tvMosqueAddress'),
        mosqueContact: document.getElementById('tvMosqueContact'),
        clock: document.getElementById('tvClock'),
        clockHour: document.getElementById('tvClockHour'),
        clockMinute: document.getElementById('tvClockMinute'),
        clockHandHour: document.getElementById('tvClockHandHour'),
        clockHandMinute: document.getElementById('tvClockHandMinute'),
        gregorianDate: document.getElementById('tvGregorianDate'),
        hijriDate: document.getElementById('tvHijriDate'),
        nextPrayerName: document.getElementById('tvNextPrayerName'),
        nextPrayerCountdown: document.getElementById('tvNextPrayerCountdown'),
        slideContent: document.getElementById('tvSlideContent'),
        footer: document.getElementById('tvFooter'),
        tickerViewport: document.getElementById('tvTickerViewport'),
        tickerTrack: document.getElementById('tvTickerTrack'),
        worshipOverlay: document.getElementById('tvWorshipOverlay'),
        overlaySubtitle: document.getElementById('tvOverlaySubtitle'),
        overlayTitle: document.getElementById('tvOverlayTitle'),
        overlayCountdown: document.getElementById('tvOverlayCountdown'),
        overlayInstruction: document.getElementById('tvOverlayInstruction'),
        overlayMeta: document.getElementById('tvOverlayMeta'),
        dimOverlay: document.getElementById('tvDimOverlay'),
        dimClock: document.getElementById('tvDimClock'),
        emergencyOverlay: document.getElementById('tvEmergencyOverlay'),
        emergencyTitle: document.getElementById('tvEmergencyTitle'),
        emergencyBody: document.getElementById('tvEmergencyBody'),
        emergencyExpiry: document.getElementById('tvEmergencyExpiry'),
        debugToggle: document.getElementById('tvDebugToggle'),
        debugPanel: document.getElementById('tvDebugPanel'),
        debugRealMode: document.getElementById('tvDebugRealMode'),
        debugMode: document.getElementById('tvDebugMode'),
        debugSlide: document.getElementById('tvDebugSlide'),
        debugPrev: document.getElementById('tvDebugPrev'),
        debugPause: document.getElementById('tvDebugPause'),
        debugNext: document.getElementById('tvDebugNext'),
        debugAudioTest: document.getElementById('tvDebugAudioTest'),
        debugHiddenBadge: document.getElementById('tvDebugHiddenBadge'),
        adhanAudioHint: document.getElementById('tvAdhanAudioHint'),
    };

    const ADHAN_BEEP_DURATION_SECONDS = 30;
    const ADHAN_BEEP_CYCLE_MS = 1200;
    const ADHAN_BEEP_FREQ_HZ = 880;
    let sharedAudioCtx = null;
    let adhanBeepInterval = null;
    let adhanBeepStopTimer = null;
    let adhanActiveGainNodes = [];
    let adhanPendingEvent = null;

    function getOrCreateAudioContext() {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) {
            return null;
        }
        if (!sharedAudioCtx || sharedAudioCtx.state === 'closed') {
            sharedAudioCtx = new AudioCtx();
        }
        return sharedAudioCtx;
    }

    function unlockSharedAudio() {
        try {
            const ctx = getOrCreateAudioContext();
            if (ctx && ctx.state === 'suspended') {
                ctx.resume().catch(() => {});
            }
        } catch {
            // Audio unavailable
        }
    }

    function syncAdhanAudioHint(visible) {
        if (els.adhanAudioHint) {
            els.adhanAudioHint.classList.toggle('hidden', !visible);
        }
    }

    function syncDebugAudioButton() {
        if (!els.debugAudioTest) {
            return;
        }
        const active = adhanBeepInterval !== null;
        els.debugAudioTest.textContent = active ? 'Hentikan Tes Bunyi Adzan' : 'Tes Bunyi Adzan (30 dtk)';
        els.debugAudioTest.classList.toggle('tv-debug-btn-accent', !active);
    }

    function stopAdhanBeepAlert() {
        if (adhanBeepInterval !== null) {
            window.clearInterval(adhanBeepInterval);
            adhanBeepInterval = null;
        }
        if (adhanBeepStopTimer !== null) {
            window.clearTimeout(adhanBeepStopTimer);
            adhanBeepStopTimer = null;
        }
        const now = sharedAudioCtx?.currentTime ?? 0;
        for (const gain of adhanActiveGainNodes) {
            try {
                gain.gain.cancelScheduledValues(now);
                gain.gain.setValueAtTime(0, now);
            } catch {
                // Ignore already disconnected node
            }
        }
        adhanActiveGainNodes = [];
        adhanPendingEvent = null;
        syncAdhanAudioHint(false);
        syncDebugAudioButton();
    }

    function playSingleTone(ctx, startOffsetSec, durationSec = 0.16) {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        const t0 = ctx.currentTime + startOffsetSec;
        const peak = 0.22;

        osc.type = 'sine';
        osc.frequency.setValueAtTime(ADHAN_BEEP_FREQ_HZ, t0);
        gain.gain.setValueAtTime(0.0001, t0);
        gain.gain.linearRampToValueAtTime(peak, t0 + 0.015);
        gain.gain.setValueAtTime(peak, t0 + Math.max(0.02, durationSec - 0.025));
        gain.gain.exponentialRampToValueAtTime(0.0001, t0 + durationSec);

        osc.connect(gain);
        gain.connect(ctx.destination);
        adhanActiveGainNodes.push(gain);
        osc.onended = () => {
            adhanActiveGainNodes = adhanActiveGainNodes.filter((g) => g !== gain);
            try {
                osc.disconnect();
                gain.disconnect();
            } catch {
                // Ignore disconnect failure
            }
        };
        osc.start(t0);
        osc.stop(t0 + durationSec + 0.02);
    }

    function playDoubleBeepTitTit(ctx) {
        // Double-beep "tit tit": 0.16s ON, 0.12s gap, 0.16s ON (within a 1.2s cycle)
        playSingleTone(ctx, 0, 0.16);
        playSingleTone(ctx, 0.28, 0.16);
    }

    async function startAdhanBeepAlert(durationSec = ADHAN_BEEP_DURATION_SECONDS) {
        const safeDurationMs = Math.max(1000, Math.min(ADHAN_BEEP_DURATION_SECONDS * 1000, Math.round(durationSec * 1000)));
        stopAdhanBeepAlert();

        const ctx = getOrCreateAudioContext();
        if (!ctx) {
            return false;
        }
        try {
            if (ctx.state === 'suspended') {
                await Promise.race([
                    ctx.resume(),
                    new Promise((resolve) => window.setTimeout(resolve, 350)),
                ]);
            }
        } catch {
            return false;
        }
        if (ctx.state !== 'running') {
            return false;
        }

        playDoubleBeepTitTit(ctx);
        adhanBeepInterval = window.setInterval(() => {
            if (!sharedAudioCtx || sharedAudioCtx.state !== 'running') {
                stopAdhanBeepAlert();
                return;
            }
            playDoubleBeepTitTit(sharedAudioCtx);
        }, ADHAN_BEEP_CYCLE_MS);

        adhanBeepStopTimer = window.setTimeout(() => {
            stopAdhanBeepAlert();
        }, safeDurationMs);

        syncDebugAudioButton();
        return true;
    }

    function tvLabel(key) {
        return snapshot?.ui_labels?.tv?.[key] ?? DEFAULT_TV_LABELS_ID[key] ?? key;
    }

    function slideTypeLabel(type) {
        const raw = snapshot?.ui_labels?.slide_types?.[type] ?? DEFAULT_SLIDE_LABELS_ID[type] ?? (type || 'Informasi');
        return String(raw).toUpperCase();
    }

    function activeLocaleTag() {
        return (snapshot.display_settings?.display_language || 'id') === 'en' ? 'en-GB' : 'id-ID';
    }

    function prayerNameLabel(key) {
        return snapshot?.ui_labels?.prayers?.[key] ?? PRAYER_NAMES_ID[key] ?? key;
    }

    function filterActiveTimeboundItems(slide, nowMs) {
        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
        const todayIso = getLocalIsoDate(nowMs, tz);
        const d = slide?.data || {};

        if (slide?.type === 'ramadan_tarawih' || slide?.type === 'ramadan_kuliah_subuh' || slide?.type === 'ramadan_buka_bersama') {
            return (d.entries || []).filter((e) => {
                if (!e.switch_at_utc) return true;
                const ts = Date.parse(e.switch_at_utc);
                return Number.isNaN(ts) || nowMs < ts;
            });
        }

        if (slide?.type === 'serambi_booking') {
            return (d.bookings || []).filter((b) => {
                if (b.display_from_date && String(b.display_from_date) > todayIso) {
                    return false;
                }
                if (b.ends_at_utc) {
                    const endTs = Date.parse(b.ends_at_utc);
                    if (!Number.isNaN(endTs) && nowMs >= endTs) {
                        return false;
                    }
                }
                return true;
            });
        }

        return null;
    }

    function getActivePlaylist(nowMs = clock.nowMs()) {
        return (snapshot.playlist || []).filter((slide) => {
            const items = filterActiveTimeboundItems(slide, nowMs);
            return items === null || items.length > 0;
        });
    }

    function computeDynamicSlideSignature(slide, nowMs) {
        if (!slide) return '';
        const items = filterActiveTimeboundItems(slide, nowMs);
        if (items === null) return '';
        if (items.length === 0) return `${slide.slide_key}:empty`;
        const first = items[0];
        if (slide.type === 'serambi_booking') {
            const startMs = first.starts_at_utc ? Date.parse(first.starts_at_utc) : NaN;
            const live = !Number.isNaN(startMs) && nowMs >= startMs ? 'live' : 'soon';
            return `${slide.slide_key}:${first.id}:${live}:${items.length}`;
        }
        return `${slide.slide_key}:${first.ramadan_day || ''}:${first.date || ''}:${items.length}`;
    }

    function collectMediaUrls(snap) {
        const urls = [];
        if (snap.mosque?.logo_url) urls.push(snap.mosque.logo_url);
        if (snap.pinned_qris?.qris_url) urls.push(snap.pinned_qris.qris_url);
        for (const slide of snap.playlist || []) {
            if (slide.data?.poster_url) urls.push(slide.data.poster_url);
            if (slide.data?.qris_url) urls.push(slide.data.qris_url);
            if (slide.data?.media_url) urls.push(slide.data.media_url);
        }
        return urls;
    }

    function applyThemeAndTimeMode(nowMs = clock.nowMs()) {
        const rawTheme = String(snapshot.display_settings?.theme || 'navy');
        const safeTheme = ALLOWED_THEMES.has(rawTheme) ? rawTheme : 'navy';
        const timeMode = resolveTimeMode(snapshot, nowMs);

        if (document.documentElement.dataset.theme !== safeTheme) {
            document.documentElement.dataset.theme = safeTheme;
        }
        if (document.documentElement.dataset.timeMode !== timeMode) {
            document.documentElement.dataset.timeMode = timeMode;
        }
        if (root.dataset.theme !== safeTheme) {
            root.dataset.theme = safeTheme;
        }
        if (root.dataset.timeMode !== timeMode) {
            root.dataset.timeMode = timeMode;
        }
        if (els.worshipOverlay) {
            if (els.worshipOverlay.dataset.theme !== safeTheme) {
                els.worshipOverlay.dataset.theme = safeTheme;
            }
            if (els.worshipOverlay.dataset.timeMode !== timeMode) {
                els.worshipOverlay.dataset.timeMode = timeMode;
            }
        }
    }

    function syncViewportUnit() {
        const supportsCssMin = typeof window.CSS !== 'undefined'
            && typeof window.CSS.supports === 'function'
            && window.CSS.supports('width', 'min(1vw, 1vh)');

        if (supportsCssMin) {
            return;
        }

        const vw = window.innerWidth || document.documentElement.clientWidth || 1920;
        const vh = window.innerHeight || document.documentElement.clientHeight || 1080;
        const uPx = Math.max(4, Math.min(vw / 100, (vh / 100) * (16 / 9)));
        const uValue = `${uPx.toFixed(3)}px`;

        root.style.setProperty('--tv-u', uValue);
        if (els.worshipOverlay) els.worshipOverlay.style.setProperty('--tv-u', uValue);
        if (els.dimOverlay) els.dimOverlay.style.setProperty('--tv-u', uValue);
        if (els.emergencyOverlay) els.emergencyOverlay.style.setProperty('--tv-u', uValue);
    }

    syncViewportUnit();
    window.addEventListener('resize', syncViewportUnit);
    window.addEventListener('orientationchange', syncViewportUnit);

    function applyMosqueHeader() {
        applyThemeAndTimeMode();
        const m = snapshot.mosque || {};
        const mosqueName = m.name || 'Masjid';
        els.mosqueName.textContent = mosqueName;
        els.mosqueAddress.textContent = m.short_address || '';

        if (m.contact) {
            els.mosqueContact.textContent = m.contact;
            els.mosqueContact.classList.remove('hidden');
        } else {
            els.mosqueContact.classList.add('hidden');
        }

        if (els.headerBrand) {
            const isCompactBrand = Boolean(m.contact) && String(mosqueName).trim().length > 30;
            els.headerBrand.classList.toggle('tv-header-brand-compact', isCompactBrand);
        }

        if (m.logo_url) {
            els.logoImg.src = m.logo_url;
            els.logoImg.onerror = () => {
                els.logoWrap.classList.add('hidden');
                els.logoWrap.classList.remove('flex');
            };
            els.logoWrap.classList.remove('hidden');
            els.logoWrap.classList.add('flex');
        } else {
            els.logoWrap.classList.add('hidden');
            els.logoWrap.classList.remove('flex');
        }

        const hasTickerItems = Array.isArray(snapshot.running_text) && snapshot.running_text.length > 0;
        const showTicker = snapshot.display_settings?.show_ticker !== false && hasTickerItems;
        els.footer.classList.toggle('hidden', !showTicker);
        els.footer.classList.toggle('flex', showTicker);

        const fontScale = snapshot.display_settings?.ticker_font_scale || 'normal';
        els.footer.classList.remove('tv-footer-sm', 'tv-footer-normal', 'tv-footer-lg');
        els.footer.classList.add(`tv-footer-${fontScale === 'sm' || fontScale === 'lg' ? fontScale : 'normal'}`);

        const nextLabelEl = document.getElementById('tvNextPrayerLabel');
        if (nextLabelEl) {
            nextLabelEl.textContent = tvLabel('next_prayer');
        }
    }

    function renderPrayerRows(resolvedState) {
        const times = snapshot.prayer_schedule?.times || {};
        const utcObligatory = snapshot.prayer_schedule?.utc_obligatory || {};
        const iqamahRules = snapshot.prayer_schedule?.rules?.iqamah_minutes || {};
        const verified = snapshot.prayer_schedule?.verification_status === 'verified';
        const nowMs = clock.nowMs();
        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
        const nowLocalMin = getLocalMinutesOfDay(nowMs, tz);
        const obligatoryKeys = new Set(['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya']);
        const countdownLabels = {
            hours_short: tvLabel('hours_short'),
            minutes_short: tvLabel('minutes_short'),
            remaining_suffix: tvLabel('remaining_suffix'),
        };

        for (const key of Object.keys(PRAYER_NAMES_ID)) {
            if (key === 'jumuah') continue;
            const row = document.querySelector(`[data-prayer-row="${key}"]`);
            const timeEl = document.querySelector(`[data-prayer-time="${key}"]`);
            const badgeEl = document.querySelector(`[data-prayer-badge="${key}"]`);
            const countdownEl = document.querySelector(`[data-prayer-countdown="${key}"]`);
            const statusEl = document.querySelector(`[data-prayer-status="${key}"]`);
            const iqamahEl = document.querySelector(`[data-prayer-iqamah="${key}"]`);
            if (!row || !timeEl || !badgeEl) continue;

            timeEl.textContent = verified && times[key] ? times[key] : '--:--';

            if (!obligatoryKeys.has(key)) {
                if (key === 'imsak' || key === 'syuruq') {
                    const refMin = verified ? parseTimeMinutes(times[key], null) : null;
                    const refPassed = refMin !== null && refMin <= nowLocalMin;
                    row.classList.toggle('tv-prayer-card-passed', refPassed);
                }
                continue;
            }

            const isCurrent = resolvedState.activePrayer === key && resolvedState.mode !== 'NORMAL';
            const isNext = !isCurrent && resolvedState.nextPrayer === key;
            const prayerAtMs = utcObligatory[key] ? Date.parse(utcObligatory[key]) : NaN;
            const isPassed = verified && !isCurrent && !isNext && !Number.isNaN(prayerAtMs) && prayerAtMs <= nowMs;

            row.classList.toggle('tv-prayer-card-current', isCurrent);
            row.classList.toggle('tv-prayer-card-next', isNext);
            row.classList.toggle('tv-prayer-card-passed', isPassed);

            if (statusEl) {
                if (isCurrent) {
                    statusEl.textContent = tvLabel('current_badge');
                    statusEl.classList.remove('hidden');
                } else if (isNext) {
                    statusEl.textContent = tvLabel('towards');
                    statusEl.classList.remove('hidden');
                } else {
                    statusEl.textContent = '';
                    statusEl.classList.add('hidden');
                }
            }

            if (countdownEl) {
                if ((isCurrent || isNext) && verified) {
                    const sec = isCurrent && resolvedState.remainingSeconds > 0
                        ? resolvedState.remainingSeconds
                        : (resolvedState.nextPrayerAtMs ? Math.max(0, Math.ceil((resolvedState.nextPrayerAtMs - nowMs) / 1000)) : 0);
                    const formatted = formatCountdownWords(sec, countdownLabels);
                    countdownEl.textContent = formatted.text;
                    countdownEl.classList.remove('hidden');
                    row.classList.toggle('tv-prayer-card-urgent', formatted.urgent);
                } else {
                    countdownEl.textContent = '';
                    countdownEl.classList.add('hidden');
                    row.classList.remove('tv-prayer-card-urgent');
                }
            }

            if (iqamahEl) {
                if (key === 'isya') {
                    iqamahEl.textContent = '';
                } else {
                    const iqamahMin = Number(iqamahRules[key] ?? 0);
                    const iqamahTime = verified && times[key] && iqamahMin > 0
                        ? addMinutesToTimeString(times[key], iqamahMin)
                        : null;
                    iqamahEl.textContent = iqamahTime ? `${tvLabel('iqamah_label')} ${iqamahTime}` : '';
                }
            }

            if (isCurrent) {
                badgeEl.textContent = tvLabel('current_badge');
            } else if (isNext) {
                badgeEl.textContent = tvLabel('next_badge');
            } else if (isPassed) {
                badgeEl.textContent = tvLabel('passed_badge');
            } else {
                badgeEl.textContent = tvLabel('schedule_badge');
            }
        }

        if (!verified) {
            els.nextPrayerName.textContent = tvLabel('schedule_unavailable');
            els.nextPrayerCountdown.textContent = '--:--:--';
        } else if (resolvedState.nextPrayer && resolvedState.nextPrayerAtMs) {
            els.nextPrayerName.textContent = prayerNameLabel(resolvedState.nextPrayer);
            const diffSec = Math.max(0, Math.ceil((resolvedState.nextPrayerAtMs - nowMs) / 1000));
            els.nextPrayerCountdown.textContent = formatCountdown(diffSec, true);
        } else {
            els.nextPrayerName.textContent = tvLabel('finished_today');
            els.nextPrayerCountdown.textContent = '--:--:--';
        }
    }

    function renderSlideHtml(slide) {
        const d = slide.data || {};
        const pinned = snapshot.pinned_qris;
        const pinnedBlock = pinned && pinned.qris_url && slide.type !== 'donation_instruction'
            ? `<div class="tv-qris-box flex aspect-square shrink-0 items-center justify-center bg-white"><img src="${escapeHtml(pinned.qris_url)}" alt="QRIS ${escapeHtml(pinned.recipient_name)}" class="h-full w-full object-contain"></div>`
            : '';

        if (slide.type === 'education') {
            return `
                <div class="flex h-full min-h-0 flex-col justify-between tv-gap-md">
                    <div class="flex min-h-0 flex-col tv-gap-sm">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        ${d.arabic_text ? `<p class="tv-arabic tv-arabic-box bg-[var(--color-surface-subtle)] text-right text-[var(--color-ink-primary)]" dir="rtl" lang="ar">${escapeHtml(d.arabic_text)}</p>` : ''}
                        <p class="tv-slide-body font-medium text-[var(--color-ink-secondary)]">"${escapeHtml(d.translation)}"</p>
                    </div>
                    <div class="tv-slide-meta tv-divider-top flex flex-wrap justify-between font-bold text-[var(--color-ink-primary)]">
                        <span>${escapeHtml(d.source_name)} — ${escapeHtml(d.reference)}</span>
                        ${d.grade ? `<span>${escapeHtml(tvLabel('grade_label'))}: ${escapeHtml(d.grade)}</span>` : ''}
                    </div>
                </div>
            `;
        }

        if (slide.type === 'friday_schedule') {
            const localeTag = activeLocaleTag();
            const muadzinName = String(d.muadzin_name || '').trim();
            const hasMuadzin = Boolean(muadzinName);
            const upcomingRows = (d.upcoming || [])
                .filter((u) => u.friday_date && u.friday_date !== d.friday_date)
                .slice(0, 3);
            const hasUpcoming = upcomingRows.length > 0;

            const calendarIcon = `
                <svg class="tv-friday-date-icon shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="16" y1="2" x2="16" y2="6"></line>
                    <line x1="8" y1="2" x2="8" y2="6"></line>
                    <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
            `;

            const upcomingPanelHtml = hasUpcoming
                ? `
                    <aside class="tv-friday-panel tv-friday-upcoming-panel flex min-h-0 min-w-0 flex-col">
                        <div class="tv-friday-panel-header tv-friday-upcoming-header">
                            <p class="tv-friday-upcoming-title font-bold uppercase tracking-wide">${escapeHtml(tvLabel('friday_upcoming'))}</p>
                        </div>
                        <div class="tv-friday-divider"></div>
                        <div class="tv-friday-upcoming-list flex flex-1 min-h-0 flex-col ${upcomingRows.length >= 3 ? 'tv-friday-upcoming-list-3' : ''}">
                            ${upcomingRows.map((u) => {
                                const upcomingMuadzin = String(u.muadzin_name || '').trim();
                                return `
                                    <div class="tv-friday-subcard tv-friday-upcoming-card min-w-0 flex flex-col justify-center">
                                        <span class="tv-friday-pill tv-friday-pill-sm self-start font-bold">${escapeHtml(formatIsoDateForLocale(u.friday_date, localeTag))}</span>
                                        <p class="tv-friday-upcoming-name font-bold">${escapeHtml(u.khatib_name)}</p>
                                        ${upcomingMuadzin ? `<p class="tv-friday-upcoming-muadzin truncate font-medium">${escapeHtml(tvLabel('friday_muadzin'))}: ${escapeHtml(upcomingMuadzin)}</p>` : ''}
                                    </div>
                                `;
                            }).join('')}
                        </div>
                    </aside>
                `
                : '';

            return `
                <div class="tv-friday-layout ${hasUpcoming ? 'tv-friday-layout-split' : 'tv-friday-layout-single'} h-full min-h-0">
                    <section class="tv-friday-panel tv-friday-main-panel flex min-h-0 min-w-0 flex-col">
                        <div class="tv-friday-panel-header flex flex-wrap items-center justify-between tv-gap-sm">
                            <h2 class="tv-friday-heading font-bold">${escapeHtml(slide.title)}</h2>
                            <span class="tv-friday-pill tv-friday-date-pill inline-flex items-center font-bold">
                                ${calendarIcon}
                                <span>${escapeHtml(formatDayDateForLocale(d.friday_date, localeTag))}</span>
                            </span>
                        </div>
                        <div class="tv-friday-divider"></div>
                        <div class="tv-friday-officers-grid grid flex-1 min-h-0 ${hasMuadzin ? 'grid-cols-2' : 'grid-cols-1'} items-stretch">
                            <div class="tv-friday-subcard tv-friday-officer-card flex min-h-0 min-w-0 flex-col items-center justify-center text-center">
                                <span class="tv-friday-pill tv-friday-role-pill font-bold uppercase tracking-wide">${escapeHtml(tvLabel('friday_khatib'))}</span>
                                <p class="tv-friday-officer ${hasMuadzin ? '' : 'tv-friday-officer-solo'} font-bold">${escapeHtml(d.khatib_name)}</p>
                            </div>
                            ${hasMuadzin ? `
                                <div class="tv-friday-subcard tv-friday-officer-card flex min-h-0 min-w-0 flex-col items-center justify-center text-center">
                                    <span class="tv-friday-pill tv-friday-role-pill font-bold uppercase tracking-wide">${escapeHtml(tvLabel('friday_muadzin'))}</span>
                                    <p class="tv-friday-officer font-bold">${escapeHtml(muadzinName)}</p>
                                </div>
                            ` : ''}
                        </div>
                    </section>
                    ${upcomingPanelHtml}
                </div>
            `;
        }

        if (slide.type === 'finance_summary') {
            const localeTag = activeLocaleTag();
            const incomeRows = (d.income_entries || []).slice(0, 5);
            const expenseRows = (d.expense_entries || []).slice(0, 5);

            const renderFinanceTable = (title, rows, toneClass) => `
                <div class="tv-fin-panel flex min-h-0 min-w-0 flex-col bg-[var(--color-surface)]">
                    <div class="tv-fin-panel-head flex items-center justify-between ${toneClass}">
                        <span class="font-bold">${escapeHtml(title)}</span>
                        <span class="tv-fin-subnote font-semibold text-[var(--color-ink-secondary)]">${escapeHtml(tvLabel('latest_5_note'))}</span>
                    </div>
                    <div class="flex-1 min-h-0 overflow-hidden">
                        <table class="tv-fin-table w-full border-collapse">
                            <thead>
                                <tr class="text-[var(--color-ink-muted)]">
                                    <th class="text-left font-bold">${escapeHtml(tvLabel('date_col'))}</th>
                                    <th class="text-left font-bold">${escapeHtml(tvLabel('description_col'))}</th>
                                    <th class="text-right font-bold">${escapeHtml(tvLabel('amount_col'))}</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${rows.length > 0
                                    ? rows.map((r) => `
                                        <tr>
                                            <td class="whitespace-nowrap align-top font-semibold tabular-nums text-[var(--color-ink-secondary)]">${escapeHtml(formatShortDateForLocale(r.date, localeTag))}</td>
                                            <td class="tv-fin-desc align-top font-medium text-[var(--color-ink-primary)]">${escapeHtml(r.description)}</td>
                                            <td class="whitespace-nowrap align-top text-right font-bold tabular-nums ${toneClass}">${escapeHtml(r.formatted_amount)}</td>
                                        </tr>
                                    `).join('')
                                    : `<tr><td colspan="3" class="text-center font-medium text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('no_entries'))}</td></tr>`
                                }
                            </tbody>
                        </table>
                    </div>
                </div>
            `;

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-sm">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <div class="min-w-0">
                            <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                            ${d.period_label ? `<p class="tv-slide-meta font-bold text-[var(--color-brand-primary)]">${escapeHtml(d.period_label)}</p>` : ''}
                        </div>
                    </div>
                    <div class="grid flex-1 min-h-0 grid-cols-2 tv-gap-md">
                        ${renderFinanceTable(tvLabel('income'), incomeRows, 'text-[var(--color-success-fg)]')}
                        ${renderFinanceTable(tvLabel('expense'), expenseRows, 'text-[var(--color-danger-fg)]')}
                    </div>
                </div>
            `;
        }

        if (slide.type === 'finance_balance') {
            const primary = d.primary || null;
            if (!primary) {
                return '';
            }
            const periodLabel = primary.period_label || `${tvLabel('annual_year_prefix')} ${primary.year}`;
            const periodBadgeText = primary.is_current_month
                ? `${tvLabel('current_month_badge')} · ${periodLabel}`
                : periodLabel;

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-md">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <div class="min-w-0">
                            <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                            <p class="tv-slide-meta font-bold text-[var(--color-brand-primary)]">${escapeHtml(primary.label || periodLabel)}</p>
                        </div>
                        <span class="tv-slide-date-pill bg-[var(--color-brand-primary)] font-bold text-[var(--color-brand-on-primary)]">${escapeHtml(periodBadgeText)}</span>
                    </div>

                    <div class="grid flex-1 min-h-0 grid-cols-3 tv-gap-md">
                        <div class="tv-fin-balance-card tv-fin-balance-income flex min-h-0 min-w-0 flex-col justify-center bg-[var(--color-surface)]">
                            <p class="tv-fin-balance-label font-extrabold uppercase tracking-wide text-[var(--color-success-fg)]">${escapeHtml(tvLabel('total_income_label'))}</p>
                            <p class="tv-fin-balance-period font-bold text-[var(--color-ink-secondary)]">${escapeHtml(periodLabel)}</p>
                            <p class="tv-fin-balance-amount font-black tabular-nums text-[var(--color-success-fg)]">${escapeHtml(primary.formatted_income || 'Rp 0')}</p>
                        </div>
                        <div class="tv-fin-balance-card tv-fin-balance-expense flex min-h-0 min-w-0 flex-col justify-center bg-[var(--color-surface)]">
                            <p class="tv-fin-balance-label font-extrabold uppercase tracking-wide text-[var(--color-danger-fg)]">${escapeHtml(tvLabel('total_expense_label'))}</p>
                            <p class="tv-fin-balance-period font-bold text-[var(--color-ink-secondary)]">${escapeHtml(periodLabel)}</p>
                            <p class="tv-fin-balance-amount font-black tabular-nums text-[var(--color-danger-fg)]">${escapeHtml(primary.formatted_expense || 'Rp 0')}</p>
                        </div>
                        <div class="tv-fin-balance-card tv-fin-balance-closing flex min-h-0 min-w-0 flex-col justify-center bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]">
                            <p class="tv-fin-balance-label font-extrabold uppercase tracking-wide opacity-95">${escapeHtml(tvLabel('closing_balance'))}</p>
                            <p class="tv-fin-balance-amount font-black tabular-nums">${escapeHtml(primary.formatted_closing_balance || 'Rp 0')}</p>
                        </div>
                    </div>

                    ${primary.notes ? `<p class="tv-fin-balance-note shrink-0 font-semibold text-[var(--color-ink-secondary)]">${escapeHtml(primary.notes)}</p>` : ''}
                </div>
            `;
        }

        if (slide.type === 'kultum_malam_ahad' || slide.type === 'kultum_jumat_pagi') {
            const localeTag = activeLocaleTag();
            const items = (d.schedules || []).slice(0, 6);

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-md">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        ${d.time_label ? `<span class="tv-slide-date-pill bg-[var(--color-brand-primary)] font-bold text-[var(--color-brand-on-primary)]">${escapeHtml(d.time_label)}</span>` : ''}
                    </div>
                    <div class="tv-kultum-table-wrap flex-1 min-h-0 overflow-hidden bg-[var(--color-surface)]">
                        <table class="tv-kultum-table w-full border-collapse">
                            <thead>
                                <tr class="bg-[var(--color-surface-subtle)] text-[var(--color-ink-secondary)]">
                                    <th class="text-left font-bold">${escapeHtml(tvLabel('date_col'))}</th>
                                    <th class="text-left font-bold">${escapeHtml(tvLabel('speaker_col'))}</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${items.map((item, idx) => `
                                    <tr class="${idx === 0 ? 'tv-kultum-row-next' : ''}">
                                        <td class="whitespace-nowrap font-bold tabular-nums ${idx === 0 ? 'text-[var(--color-brand-primary)]' : 'text-[var(--color-ink-secondary)]'}">
                                            ${escapeHtml(formatDayDateForLocale(item.date, localeTag))}
                                        </td>
                                        <td class="font-bold text-[var(--color-ink-primary)]">
                                            <div>${escapeHtml(item.speaker_name)}</div>
                                            ${item.topic ? `<div class="tv-kultum-topic font-medium text-[var(--color-ink-secondary)]">${escapeHtml(item.topic)}</div>` : ''}
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }

        if (slide.type === 'donation_instruction') {
            return `
                <div class="flex h-full min-h-0 items-center justify-between tv-gap-lg">
                    <div class="flex min-w-0 flex-1 flex-col tv-gap-sm">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        <p class="tv-text-kicker font-bold text-[var(--color-brand-primary)]">${escapeHtml(d.recipient_name)}</p>
                        ${d.bank_name ? `<p class="tv-slide-body font-bold text-[var(--color-ink-secondary)]">${escapeHtml(d.bank_name)} — <span class="tabular-nums">${escapeHtml(d.account_number)}</span></p>` : ''}
                        ${d.account_holder ? `<p class="tv-slide-meta font-bold text-[var(--color-ink-primary)]">${escapeHtml(tvLabel('account_holder_prefix'))} ${escapeHtml(d.account_holder)}</p>` : ''}
                        <p class="tv-slide-body font-medium text-[var(--color-ink-secondary)]">${escapeHtml(d.instruction_text)}</p>
                    </div>
                    ${d.qris_url ? `<div class="tv-qris-box flex aspect-square shrink-0 items-center justify-center bg-white"><img src="${escapeHtml(d.qris_url)}" alt="QRIS ${escapeHtml(d.recipient_name)}" class="h-full w-full object-contain"></div>` : ''}
                </div>
            `;
        }

        if (slide.type === 'qurban') {
            return `
                <div class="flex h-full min-h-0 flex-col justify-between tv-gap-md">
                    <div class="flex items-center justify-between tv-gap-md">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        ${d.days_until_eid !== null ? `<span class="tv-slide-pill whitespace-nowrap bg-[var(--color-brand-primary)] font-bold tabular-nums text-[var(--color-brand-on-primary)]">${d.days_until_eid === 0 ? escapeHtml(tvLabel('today')) : `H-${d.days_until_eid}`}</span>` : ''}
                    </div>
                    <div class="grid grid-cols-2 tv-gap-sm">
                        <div class="tv-card-pad tv-card-pad-accent flex min-w-0 flex-col bg-[var(--color-surface-subtle)] tv-gap-sm">
                            <p class="tv-text-label font-bold text-[var(--color-ink-secondary)]">${escapeHtml(tvLabel('received_cows'))}</p>
                            <p class="tv-text-xl font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(d.received_cows)} ${escapeHtml(tvLabel('cows_unit'))}</p>
                            ${d.target_cows ? `<p class="tv-text-label font-bold text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('target_label'))}: ${escapeHtml(d.target_cows)} ${escapeHtml(tvLabel('cows_unit').toLowerCase())}</p>` : ''}
                        </div>
                        <div class="tv-card-pad flex min-w-0 flex-col bg-[var(--color-canvas)] tv-gap-sm">
                            ${d.slaughter_starts_at ? `<p class="tv-text-md font-bold">${escapeHtml(tvLabel('slaughter_label'))}: ${escapeHtml(d.slaughter_starts_at)}</p>` : ''}
                            ${d.venue ? `<p class="tv-slide-meta font-bold">${escapeHtml(d.venue)}</p>` : ''}
                            ${d.distribution_starts_at ? `<p class="tv-text-md font-bold">${escapeHtml(tvLabel('distribution_label'))}: ${escapeHtml(d.distribution_starts_at)}</p>` : ''}
                            ${d.distribution_info ? `<p class="tv-slide-meta font-bold text-[var(--color-ink-secondary)]">${escapeHtml(d.distribution_info)}</p>` : ''}
                        </div>
                    </div>
                </div>
            `;
        }

        if (slide.type === 'ramadan_tarawih') {
            const nowMs = clock.nowMs();
            const localeTag = activeLocaleTag();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const entries = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = entries[0];
            if (!active) return '';
            const upcoming = entries.slice(1, 5);
            const isTonight = active.date === todayIso;
            const badgeClass = isTonight ? 'tv-ramadan-badge-now' : 'tv-ramadan-badge-next';
            const badgeText = isTonight ? tvLabel('tarawih_tonight') : tvLabel('tarawih_next');

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-md">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        <span class="tv-slide-date-pill bg-[var(--color-surface-subtle)] font-bold text-[var(--color-brand-primary)]">
                            ${escapeHtml(tvLabel('ramadan_night_prefix'))}${escapeHtml(active.ramadan_day)} / ${escapeHtml(d.duration_days || 30)} ${escapeHtml(tvLabel('ramadan_nights_unit'))}
                        </span>
                    </div>
                    <div class="grid flex-1 min-h-0 ${upcoming.length > 0 ? 'grid-cols-[1.35fr_1fr]' : 'grid-cols-1'} tv-gap-md items-stretch">
                        <div class="tv-card-pad tv-card-pad-accent flex min-w-0 flex-col justify-between bg-[var(--color-surface)] tv-gap-sm">
                            <div class="flex flex-wrap items-center justify-between tv-gap-sm">
                                <span class="tv-ramadan-badge ${badgeClass} font-bold uppercase tracking-wide">${escapeHtml(badgeText)}</span>
                                <span class="tv-text-label font-bold text-[var(--color-ink-secondary)]">${escapeHtml(active.time_label || "Ba'da Isya")}</span>
                            </div>
                            <div class="flex flex-col tv-gap-sm my-auto">
                                <p class="tv-text-kicker font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('tarawih_speaker'))}</p>
                                <p class="tv-ramadan-hero-name font-bold text-[var(--color-ink-primary)]">${escapeHtml(active.speaker_name)}</p>
                                ${active.topic ? `<p class="tv-slide-body font-semibold text-[var(--color-ink-secondary)]">${escapeHtml(active.topic)}</p>` : ''}
                            </div>
                            <div class="tv-slide-meta tv-divider-top flex flex-wrap items-center justify-between font-bold text-[var(--color-ink-secondary)]">
                                <span>${escapeHtml(tvLabel('ramadan_night_prefix'))}${escapeHtml(active.ramadan_day)} ${escapeHtml(tvLabel('ramadan_day_suffix'))} ${escapeHtml(d.hijri_year || '')} H</span>
                                <span>${escapeHtml(formatDayDateForLocale(active.date, localeTag))}</span>
                            </div>
                        </div>
                        ${upcoming.length > 0 ? `
                            <div class="tv-upcoming-box min-w-0 bg-[var(--color-surface)]">
                                <p class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('tarawih_upcoming'))}</p>
                                <div class="flex flex-1 min-h-0 flex-col justify-between tv-gap-sm">
                                    ${upcoming.map((item) => `
                                        <div class="tv-upcoming-item min-w-0 bg-[var(--color-surface-subtle)]">
                                            <div class="flex items-center justify-between tv-gap-sm">
                                                <span class="tv-text-label font-bold text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('ramadan_night_prefix'))}${escapeHtml(item.ramadan_day)}</span>
                                                <span class="tv-text-label font-semibold tabular-nums text-[var(--color-ink-secondary)]">${escapeHtml(formatShortDateForLocale(item.date, localeTag))}</span>
                                            </div>
                                            <p class="tv-text-md truncate font-bold text-[var(--color-ink-primary)]">${escapeHtml(item.speaker_name)}</p>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `;
        }

        if (slide.type === 'ramadan_kuliah_subuh') {
            const nowMs = clock.nowMs();
            const localeTag = activeLocaleTag();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const entries = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = entries[0];
            if (!active) return '';
            const upcoming = entries.slice(1, 5);
            const isToday = active.date === todayIso;
            const badgeClass = isToday ? 'tv-ramadan-badge-now' : 'tv-ramadan-badge-next';
            const badgeText = isToday ? tvLabel('kuliah_subuh_today') : tvLabel('kuliah_subuh_next');

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-md">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        <span class="tv-slide-date-pill bg-[var(--color-surface-subtle)] font-bold text-[var(--color-brand-primary)]">
                            ${escapeHtml(active.ramadan_day)} ${escapeHtml(tvLabel('ramadan_day_suffix'))} · ${escapeHtml(active.time_label || "Ba'da Subuh")}
                        </span>
                    </div>
                    <div class="grid flex-1 min-h-0 ${upcoming.length > 0 ? 'grid-cols-[1.35fr_1fr]' : 'grid-cols-1'} tv-gap-md items-stretch">
                        <div class="tv-card-pad tv-card-pad-accent flex min-w-0 flex-col justify-between bg-[var(--color-surface)] tv-gap-sm">
                            <div class="flex flex-wrap items-center justify-between tv-gap-sm">
                                <span class="tv-ramadan-badge ${badgeClass} font-bold uppercase tracking-wide">${escapeHtml(badgeText)}</span>
                                <span class="tv-text-label font-bold text-[var(--color-ink-secondary)]">${escapeHtml(formatDayDateForLocale(active.date, localeTag))}</span>
                            </div>
                            <div class="flex flex-col tv-gap-sm my-auto">
                                <p class="tv-text-kicker font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('kuliah_subuh_speaker'))}</p>
                                <p class="tv-ramadan-hero-name font-bold text-[var(--color-ink-primary)]">${escapeHtml(active.speaker_name)}</p>
                                ${active.topic ? `<p class="tv-slide-meta font-semibold text-[var(--color-ink-secondary)]">${escapeHtml(active.topic)}</p>` : ''}
                            </div>
                            <div class="tv-ramadan-mc-box flex items-center justify-between bg-[var(--color-surface-subtle)]">
                                <span class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-secondary)]">${escapeHtml(tvLabel('kuliah_subuh_mc'))}</span>
                                <span class="tv-text-lg font-bold text-[var(--color-ink-primary)]">${escapeHtml(active.mc_name || '-')}</span>
                            </div>
                        </div>
                        ${upcoming.length > 0 ? `
                            <div class="tv-upcoming-box min-w-0 bg-[var(--color-surface)]">
                                <p class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('kuliah_subuh_upcoming'))}</p>
                                <div class="flex flex-1 min-h-0 flex-col justify-between tv-gap-sm">
                                    ${upcoming.map((item) => `
                                        <div class="tv-upcoming-item min-w-0 bg-[var(--color-surface-subtle)]">
                                            <div class="flex items-center justify-between tv-gap-sm">
                                                <span class="tv-text-label font-bold text-[var(--color-brand-primary)]">${escapeHtml(item.ramadan_day)} ${escapeHtml(tvLabel('ramadan_day_suffix'))}</span>
                                                <span class="tv-text-label font-semibold tabular-nums text-[var(--color-ink-secondary)]">${escapeHtml(formatShortDateForLocale(item.date, localeTag))}</span>
                                            </div>
                                            <p class="tv-text-md truncate font-bold text-[var(--color-ink-primary)]">${escapeHtml(item.speaker_name)}</p>
                                            ${item.mc_name ? `<p class="tv-text-label truncate font-semibold text-[var(--color-ink-secondary)]">MC: ${escapeHtml(item.mc_name)}</p>` : ''}
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `;
        }

        if (slide.type === 'ramadan_buka_bersama') {
            const nowMs = clock.nowMs();
            const localeTag = activeLocaleTag();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const entries = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = entries[0];
            if (!active) return '';
            const upcoming = entries.slice(1, 5);
            const isToday = active.date === todayIso;
            const badgeClass = isToday ? 'tv-ramadan-badge-now' : 'tv-ramadan-badge-next';
            const badgeText = isToday ? tvLabel('buka_bersama_today') : tvLabel('buka_bersama_next');

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-md">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        <span class="tv-slide-date-pill bg-[var(--color-surface-subtle)] font-bold text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('every_friday_ramadan'))}</span>
                    </div>
                    <div class="grid flex-1 min-h-0 ${upcoming.length > 0 ? 'grid-cols-[1.28fr_1fr]' : 'grid-cols-1'} tv-gap-md items-stretch">
                        <div class="tv-card-pad tv-card-pad-accent flex min-w-0 flex-col justify-between bg-[var(--color-surface)] tv-gap-sm">
                            <div class="flex flex-wrap items-center justify-between tv-gap-sm">
                                <span class="tv-ramadan-badge ${badgeClass} font-bold uppercase tracking-wide">${escapeHtml(badgeText)}</span>
                                <span class="tv-text-label font-bold text-[var(--color-ink-secondary)]">
                                    ${escapeHtml(tvLabel('friday_index_prefix'))}${escapeHtml(active.friday_index)} · ${escapeHtml(formatDayDateForLocale(active.date, localeTag))}
                                </span>
                            </div>
                            <div class="flex flex-col tv-gap-sm my-auto">
                                <p class="tv-text-kicker font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('buka_bersama_speaker'))}</p>
                                <p class="tv-ramadan-hero-name font-bold text-[var(--color-ink-primary)]">${escapeHtml(active.speaker_name || active.title)}</p>
                                ${active.speaker_name && active.title ? `<p class="tv-slide-meta font-semibold text-[var(--color-ink-secondary)]">${escapeHtml(active.title)}</p>` : ''}
                                <p class="tv-text-md font-bold text-[var(--color-brand-primary)]">
                                    ${escapeHtml(active.start_time || '16:30')} WIB ${active.venue ? `· ${escapeHtml(active.venue)}` : ''}
                                </p>
                            </div>
                            <div class="tv-ramadan-mc-box flex items-center justify-between bg-[var(--color-surface-subtle)]">
                                <span class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-secondary)]">${escapeHtml(tvLabel('buka_bersama_mc'))}</span>
                                <span class="tv-text-lg font-bold text-[var(--color-ink-primary)]">${escapeHtml(active.mc_name || '-')}</span>
                            </div>
                        </div>
                        ${upcoming.length > 0 ? `
                            <div class="tv-upcoming-box min-w-0 bg-[var(--color-surface)]">
                                <p class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('buka_bersama_upcoming'))}</p>
                                <div class="flex flex-1 min-h-0 flex-col justify-between tv-gap-sm">
                                    ${upcoming.map((item) => `
                                        <div class="tv-upcoming-item min-w-0 bg-[var(--color-surface-subtle)]">
                                            <div class="flex items-center justify-between tv-gap-sm">
                                                <span class="tv-text-label font-bold text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('friday_index_prefix'))}${escapeHtml(item.friday_index)} (${escapeHtml(item.ramadan_day || '')} ${escapeHtml(tvLabel('ramadan_day_suffix'))})</span>
                                                <span class="tv-text-label font-semibold tabular-nums text-[var(--color-ink-secondary)]">${escapeHtml(formatShortDateForLocale(item.date, localeTag))}</span>
                                            </div>
                                            <p class="tv-text-md truncate font-bold text-[var(--color-ink-primary)]">${escapeHtml(item.speaker_name || item.title)}</p>
                                            ${item.mc_name ? `<p class="tv-text-label truncate font-semibold text-[var(--color-ink-secondary)]">MC: ${escapeHtml(item.mc_name)}</p>` : ''}
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `;
        }

        if (slide.type === 'serambi_booking') {
            const nowMs = clock.nowMs();
            const localeTag = activeLocaleTag();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const bookings = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = bookings[0];
            if (!active) return '';
            const upcoming = bookings.slice(1, 5);

            const startMs = active.starts_at_utc ? Date.parse(active.starts_at_utc) : NaN;
            const isOngoing = !Number.isNaN(startMs) && nowMs >= startMs;
            const isToday = active.booking_date === todayIso;
            const statusClass = isOngoing
                ? 'tv-serambi-badge-live'
                : (isToday ? 'tv-ramadan-badge-now' : 'tv-ramadan-badge-next');
            const statusText = isOngoing
                ? tvLabel('serambi_ongoing')
                : (isToday ? tvLabel('serambi_today') : tvLabel('serambi_scheduled'));

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-md">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        <span class="tv-slide-date-pill bg-[var(--color-surface-subtle)] font-bold text-[var(--color-brand-primary)]">
                            ${escapeHtml(bookings.length)} ${escapeHtml(tvLabel('serambi_booked_badge'))}
                        </span>
                    </div>
                    <div class="grid flex-1 min-h-0 ${upcoming.length > 0 ? 'grid-cols-[1.28fr_1fr]' : 'grid-cols-1'} tv-gap-md items-stretch">
                        <div class="tv-card-pad tv-card-pad-accent flex min-w-0 flex-col justify-between bg-[var(--color-surface)] tv-gap-sm">
                            <div class="flex flex-wrap items-center justify-between tv-gap-sm">
                                <div class="flex flex-wrap items-center tv-gap-sm">
                                    <span class="tv-ramadan-badge ${statusClass} font-bold uppercase tracking-wide">${escapeHtml(statusText)}</span>
                                    <span class="tv-serambi-cat-pill bg-[var(--color-surface-subtle)] font-bold text-[var(--color-ink-secondary)]">${escapeHtml(active.category_label || active.category)}</span>
                                </div>
                                <span class="tv-text-label font-bold text-[var(--color-brand-primary)]">${escapeHtml(active.area_name)}</span>
                            </div>

                            <div class="flex flex-col tv-gap-sm my-auto">
                                <p class="tv-ramadan-hero-name font-bold text-[var(--color-ink-primary)]">${escapeHtml(active.event_name)}</p>
                                <p class="tv-text-kicker font-bold tabular-nums text-[var(--color-brand-primary)]">
                                    ${escapeHtml(formatDayDateForLocale(active.booking_date, localeTag))} · ${escapeHtml(active.start_time)} – ${escapeHtml(active.end_time)} WIB
                                </p>
                                ${active.notes ? `<p class="tv-slide-meta font-medium text-[var(--color-ink-secondary)]">${escapeHtml(active.notes)}</p>` : ''}
                            </div>

                            <div class="tv-ramadan-mc-box grid grid-cols-2 tv-gap-sm bg-[var(--color-surface-subtle)]">
                                <div class="min-w-0">
                                    <p class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('serambi_organizer'))}</p>
                                    <p class="tv-text-md truncate font-bold text-[var(--color-ink-primary)]">${escapeHtml(active.organizer_name)}</p>
                                </div>
                                <div class="min-w-0">
                                    <p class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('serambi_contact'))}</p>
                                    <p class="tv-text-md truncate font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(active.contact_name)} · ${escapeHtml(active.contact_phone)}</p>
                                </div>
                            </div>
                        </div>
                        ${upcoming.length > 0 ? `
                            <div class="tv-upcoming-box min-w-0 bg-[var(--color-surface)]">
                                <p class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('serambi_upcoming'))}</p>
                                <div class="flex flex-1 min-h-0 flex-col justify-between tv-gap-sm">
                                    ${upcoming.map((b) => `
                                        <div class="tv-upcoming-item min-w-0 bg-[var(--color-surface-subtle)]">
                                            <div class="flex items-center justify-between tv-gap-sm">
                                                <span class="tv-text-label font-bold text-[var(--color-brand-primary)]">${escapeHtml(formatShortDateForLocale(b.booking_date, localeTag))} · ${escapeHtml(b.start_time)}–${escapeHtml(b.end_time)}</span>
                                                <span class="tv-text-label truncate font-semibold text-[var(--color-ink-secondary)]">${escapeHtml(b.area_name)}</span>
                                            </div>
                                            <p class="tv-text-md truncate font-bold text-[var(--color-ink-primary)]">${escapeHtml(b.event_name)}</p>
                                            <p class="tv-text-label truncate font-semibold tabular-nums text-[var(--color-ink-secondary)]">${escapeHtml(b.organizer_name)} · WA: ${escapeHtml(b.contact_phone)}</p>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `;
        }

        if (slide.type === 'ramadan_activity' || slide.type === 'ramadan_finance') {
            const itemsHtml = slide.type === 'ramadan_activity'
                ? (d.activities || []).slice(0, 4).map((a) => `
                    <div class="tv-row-pad flex min-w-0 items-center justify-between bg-[var(--color-surface-subtle)]">
                        <div class="min-w-0"><p class="tv-text-md font-bold">${escapeHtml(a.title)}</p><p class="tv-slide-meta font-bold text-[var(--color-ink-secondary)]">${escapeHtml(a.speaker_name || '')}</p></div>
                        <span class="tv-text-md shrink-0 font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(formatIsoDateForLocale(a.date, activeLocaleTag()))} · ${escapeHtml(a.time)}</span>
                    </div>`).join('')
                : (d.categories || []).map((c) => `
                    <div class="tv-row-pad flex min-w-0 items-center justify-between bg-[var(--color-surface-subtle)]">
                        <span class="tv-text-md min-w-0 font-bold">${escapeHtml(c.name)}</span>
                        <span class="tv-text-lg shrink-0 font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(c.formatted_total)}</span>
                    </div>`).join('');

            return `
                <div class="flex h-full min-h-0 flex-col justify-between tv-gap-md">
                    <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                    <div class="flex min-h-0 flex-col tv-gap-sm">${itemsHtml}</div>
                </div>
            `;
        }

        if (slide.type === 'phbi_countdown') {
            return `
                <div class="flex h-full min-h-0 flex-col items-center justify-center text-center tv-gap-md">
                    <p class="tv-text-kicker font-bold text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('phbi_label'))}</p>
                    <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                    <p class="tv-text-2xl font-bold tabular-nums text-[var(--color-brand-primary)]">${d.is_today ? escapeHtml(tvLabel('today')) : `${d.days_remaining} ${escapeHtml(tvLabel('days_remaining'))}`}</p>
                    <p class="tv-slide-meta font-bold text-[var(--color-ink-primary)]">${escapeHtml(formatIsoDateForLocale(d.event_date, activeLocaleTag()))} ${d.hijri_reference ? `· ${escapeHtml(d.hijri_reference)}` : ''}</p>
                </div>
            `;
        }

        if (slide.type === 'gallery' && d.media_url) {
            const fitClass = d.crop_mode === 'cover' ? 'object-cover' : 'object-contain';
            return `
                <div class="tv-poster-stage flex h-full min-h-0 w-full items-center justify-center">
                    <div class="tv-poster-frame aspect-video flex max-h-full max-w-full items-center justify-center overflow-hidden bg-[var(--color-surface)]">
                        ${d.kind === 'video'
                            ? `<video src="${escapeHtml(d.media_url)}" autoplay muted playsinline class="h-full w-full ${fitClass}"></video>`
                            : `<img src="${escapeHtml(d.media_url)}" alt="${escapeHtml(slide.title)}" class="h-full w-full ${fitClass}">`}
                    </div>
                </div>
            `;
        }

        // Default structured card: Event, Announcement, Lelayu
        return `
            <div class="flex h-full min-h-0 min-w-0 items-stretch justify-between tv-gap-lg">
                <div class="flex min-h-0 min-w-0 flex-1 flex-col justify-between tv-gap-md">
                    <div class="flex min-h-0 flex-col tv-gap-sm">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        ${d.speaker_name ? `<p class="tv-text-kicker font-bold text-[var(--color-brand-primary)]">${escapeHtml(d.speaker_name)}</p>` : ''}
                        ${d.theme ? `<p class="tv-slide-body font-bold text-[var(--color-ink-secondary)]">${escapeHtml(d.theme)}</p>` : ''}
                        ${d.body || d.description ? `<p class="tv-slide-body line-clamp-5 font-medium text-[var(--color-ink-secondary)]">${escapeHtml((d.body || d.description).replace(/<[^>]+>/g, ''))}</p>` : ''}
                    </div>
                    <div class="tv-slide-meta tv-divider-top flex flex-wrap justify-start font-bold text-[var(--color-ink-primary)]">
                        ${d.starts_at_local ? `<span>${escapeHtml(tvLabel('time_label'))}: ${escapeHtml(d.starts_at_local)}</span>` : ''}
                        ${d.venue ? `<span>${escapeHtml(tvLabel('location_label'))}: ${escapeHtml(d.venue)}</span>` : ''}
                        ${d.public_contact ? `<span>${escapeHtml(tvLabel('contact_label'))}: ${escapeHtml(d.public_contact)}</span>` : ''}
                    </div>
                </div>
                ${d.poster_url ? `<div class="tv-slide-poster flex w-[38%] min-h-0 shrink-0 items-center justify-center overflow-hidden bg-[var(--color-canvas)]"><img src="${escapeHtml(d.poster_url)}" alt="${escapeHtml(slide.title)}" class="block h-full w-full max-h-full max-w-full ${d.crop_mode === 'cover' ? 'object-cover' : 'object-contain'}"></div>` : pinnedBlock}
            </div>
        `;
    }

    function postPreviewState() {
        if (!isPreviewMode || window.parent === window) {
            return;
        }
        const slides = getActivePlaylist();
        const activeSlide = slides[currentSlideIdx] || null;
        window.parent.postMessage({
            type: 'mdis:preview_state',
            slideIndex: currentSlideIdx,
            totalSlides: slides.length,
            slideTitle: activeSlide?.title || '',
            slideType: activeSlide?.type || '',
            slideKey: activeSlide?.slide_key || '',
            simMode: previewSimMode,
            resolvedMode: lastMode,
            theme: root.dataset.theme || 'navy',
            timeMode: snapshot.display_settings?.time_mode || (snapshot.display_settings?.auto_night_mode === false ? 'day' : 'auto'),
            resolvedTimeMode: root.dataset.timeMode || 'day',
            autoPlay: previewAutoPlay,
        }, window.location.origin);
    }

    function syncDebugStatus() {
        if (!isDebugMode) {
            return;
        }
        const realLabel = DEBUG_MODE_LABELS_ID[lastRealMode] || lastRealMode;
        const prayerSuffix = lastRealPrayer ? ` (${prayerNameLabel(lastRealPrayer)})` : '';
        if (els.debugRealMode) {
            els.debugRealMode.textContent = `Mode asli: ${realLabel}${prayerSuffix}`;
        }
        if (els.debugMode && els.debugMode.value !== previewSimMode) {
            els.debugMode.value = previewSimMode;
        }
        if (els.debugPause) {
            els.debugPause.textContent = previewAutoPlay ? 'Jeda' : 'Lanjut';
            els.debugPause.setAttribute('aria-pressed', previewAutoPlay ? 'false' : 'true');
        }
        if (els.debugToggle) {
            const simLabel = DEBUG_MODE_LABELS_ID[previewSimMode] || previewSimMode;
            els.debugToggle.textContent = `DEBUG · ${simLabel}`;
        }
    }

    function syncDebugSlideOptions(slides) {
        if (!isDebugMode || !els.debugSlide) {
            return;
        }
        const sig = slides
            .map((s, idx) => `${idx}:${s.slide_key || ''}:${s.title || ''}:${s.debug_hidden ? 1 : 0}`)
            .join('|');

        if (sig !== lastDebugOptionsSig) {
            lastDebugOptionsSig = sig;
            if (slides.length === 0) {
                els.debugSlide.innerHTML = '<option value="" disabled>(Tidak ada slide)</option>';
                els.debugSlide.disabled = true;
            } else {
                els.debugSlide.disabled = false;
                els.debugSlide.innerHTML = slides
                    .map((s, idx) => {
                        const hiddenTag = s.debug_hidden ? '[TERSEMBUNYI] ' : '';
                        const title = s.title || slideTypeLabel(s.type);
                        return `<option value="${idx}">#${idx + 1} ${escapeHtml(hiddenTag)}${escapeHtml(title)} (${escapeHtml(s.type || '')})</option>`;
                    })
                    .join('');
            }
        }

        if (slides.length > 0) {
            els.debugSlide.value = String(currentSlideIdx);
        }
    }

    function initDebugPanel() {
        if (!isDebugMode) {
            return;
        }

        const togglePanel = () => {
            if (!els.debugPanel || !els.debugToggle) {
                return;
            }
            const willOpen = els.debugPanel.classList.contains('hidden');
            els.debugPanel.classList.toggle('hidden', !willOpen);
            els.debugToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        };

        const goPrevSlide = () => {
            const activeSlides = getActivePlaylist();
            if (activeSlides.length > 0) {
                currentSlideIdx = (currentSlideIdx - 1 + activeSlides.length) % activeSlides.length;
                renderCurrentSlide();
            }
        };

        const goNextSlide = () => {
            const activeSlides = getActivePlaylist();
            if (activeSlides.length > 0) {
                currentSlideIdx = (currentSlideIdx + 1) % activeSlides.length;
                renderCurrentSlide();
            }
        };

        const toggleAutoPlay = () => {
            previewAutoPlay = !previewAutoPlay;
            const activeSlides = getActivePlaylist();
            const active = activeSlides[currentSlideIdx];
            scheduleNextSlide(active?.duration_seconds || snapshot.display_settings?.default_slide_duration_seconds || 25);
            syncDebugStatus();
        };

        if (els.debugToggle) {
            els.debugToggle.addEventListener('click', togglePanel);
        }

        if (els.debugMode) {
            els.debugMode.value = previewSimMode;
            els.debugMode.addEventListener('change', (e) => {
                const nextMode = String(e.target.value || 'NORMAL');
                if (!DEBUG_SIM_MODES.has(nextMode)) {
                    return;
                }
                previewSimMode = nextMode;
                previewSimStartMs = performance.now();
                saveDebugMode(previewSimMode);
                updateClockAndState();
                syncDebugStatus();
            });
        }

        if (els.debugSlide) {
            els.debugSlide.addEventListener('change', (e) => {
                const activeSlides = getActivePlaylist();
                const idx = Number(e.target.value);
                if (activeSlides.length > 0 && Number.isInteger(idx) && idx >= 0 && idx < activeSlides.length) {
                    currentSlideIdx = idx;
                    renderCurrentSlide();
                }
            });
        }

        if (els.debugPrev) {
            els.debugPrev.addEventListener('click', goPrevSlide);
        }
        if (els.debugNext) {
            els.debugNext.addEventListener('click', goNextSlide);
        }
        if (els.debugPause) {
            els.debugPause.addEventListener('click', toggleAutoPlay);
        }
        if (els.debugAudioTest) {
            els.debugAudioTest.addEventListener('click', async () => {
                if (adhanBeepInterval !== null) {
                    stopAdhanBeepAlert();
                } else {
                    await startAdhanBeepAlert(ADHAN_BEEP_DURATION_SECONDS);
                }
            });
        }

        window.addEventListener('keydown', (e) => {
            if (e.key === 'F2') {
                e.preventDefault();
                togglePanel();
                return;
            }

            if (e.ctrlKey || e.metaKey || e.altKey) {
                return;
            }

            const tag = (e.target && e.target.tagName ? e.target.tagName : '').toUpperCase();
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || e.target?.isContentEditable) {
                return;
            }

            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                goPrevSlide();
            } else if (e.key === 'ArrowRight') {
                e.preventDefault();
                goNextSlide();
            } else if (e.key === 'p' || e.key === 'P') {
                e.preventDefault();
                toggleAutoPlay();
            }
        });

        syncDebugStatus();
    }

    function resolveSimulatedPrayerState(resolved, nowMs) {
        if (!isSimEnabled || previewSimMode === 'LIVE') {
            return resolved;
        }

        const elapsedSec = Math.max(0, Math.floor((performance.now() - previewSimStartMs) / 1000));
        const targetPrayer = resolved.nextPrayer || 'maghrib';

        if (previewSimMode === 'NORMAL') {
            return {
                ...resolved,
                mode: 'NORMAL',
                activePrayer: null,
                emergency: null,
                remainingSeconds: 0,
            };
        }

        if (previewSimMode === 'PRE_ADHAN') {
            const total = 600;
            return {
                ...resolved,
                mode: 'PRE_ADHAN',
                activePrayer: targetPrayer,
                emergency: null,
                remainingSeconds: Math.max(1, total - (elapsedSec % total)),
            };
        }

        if (previewSimMode === 'ADHAN') {
            const total = 240;
            const startedAtMs = Date.now() - elapsedSec * 1000;
            return {
                ...resolved,
                mode: 'ADHAN',
                activePrayer: targetPrayer,
                stateEventKey: `debug:${targetPrayer}:ADHAN:${Math.round(previewSimStartMs)}`,
                stateStartedAtMs: startedAtMs,
                emergency: null,
                remainingSeconds: Math.max(1, total - (elapsedSec % total)),
            };
        }

        if (previewSimMode === 'IQAMAH') {
            const rawIq = snapshot.prayer_schedule?.rules?.iqamah_minutes?.[targetPrayer];
            const iqMin = Math.max(1, Number(rawIq && Number(rawIq) > 0 ? rawIq : 10));
            const total = Math.max(60, iqMin * 60);
            return {
                ...resolved,
                mode: 'IQAMAH',
                activePrayer: targetPrayer,
                emergency: null,
                remainingSeconds: Math.max(1, total - (elapsedSec % total)),
            };
        }

        if (previewSimMode === 'SALAH_DIM') {
            return {
                ...resolved,
                mode: 'SALAH_DIM',
                activePrayer: targetPrayer,
                emergency: null,
                remainingSeconds: 0,
            };
        }

        if (previewSimMode === 'JUMUAH_KHUTBAH') {
            return {
                ...resolved,
                mode: 'JUMUAH_KHUTBAH',
                activePrayer: 'dzuhur',
                emergency: null,
                remainingSeconds: 0,
            };
        }

        if (previewSimMode === 'EMERGENCY') {
            return {
                ...resolved,
                mode: 'EMERGENCY',
                activePrayer: null,
                emergency: {
                    id: 'preview-simulation',
                    title: 'SIMULASI DARURAT KESELAMATAN',
                    body: 'Contoh tampilan interupsi darurat kritis. Pesan darurat asli akan menginterupsi seluruh mode layar TV masjid.',
                    ends_at: new Date(nowMs + 10 * 60000).toISOString(),
                },
                remainingSeconds: 600,
            };
        }

        return resolved;
    }

    function renderCurrentSlide() {
        const nowMs = clock.nowMs();
        const slides = getActivePlaylist(nowMs);
        if (slides.length === 0) {
            if (els.stageBackdrop) els.stageBackdrop.innerHTML = '';
            root.classList.remove('tv-is-gallery');
            root.classList.remove('tv-is-friday-split');
            if (els.debugHiddenBadge) {
                els.debugHiddenBadge.classList.add('hidden');
            }
            lastActiveSlideSignature = '';
            els.slideContent.innerHTML = `
                <div class="flex h-full min-h-0 flex-col items-center justify-center text-center tv-gap-md">
                    <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(snapshot.mosque?.name || 'Masjid')}</h2>
                    <p class="tv-slide-body font-medium text-[var(--color-ink-secondary)]">${escapeHtml(snapshot.mosque?.short_address || '')}</p>
                </div>
            `;
            syncDebugSlideOptions(slides);
            postPreviewState();
            return;
        }

        if (currentSlideIdx >= slides.length) {
            currentSlideIdx = 0;
        }

        const slide = slides[currentSlideIdx];
        lastActiveSlideSignature = computeDynamicSlideSignature(slide, nowMs);
        syncDebugSlideOptions(slides);
        els.slideContent.style.opacity = '0';

        window.setTimeout(() => {
            const isPoster = slide.type === 'gallery' && Boolean(slide.data?.media_url);
            if (els.stageBackdrop) {
                els.stageBackdrop.innerHTML = '';
            }
            root.classList.remove('tv-is-gallery');
            root.classList.toggle('tv-is-poster', isPoster);
            root.classList.toggle('tv-is-friday-split', slide.type === 'friday_schedule');
            if (els.debugHiddenBadge) {
                els.debugHiddenBadge.classList.toggle('hidden', !Boolean(slide.debug_hidden));
            }
            els.slideContent.innerHTML = renderSlideHtml(slide);

            const imgs = els.slideContent.querySelectorAll('img');
            imgs.forEach((img) => {
                img.addEventListener('error', () => {
                    img.style.display = 'none';
                    if (!isPreviewMode) {
                        client.sendAck('asset_failed', snapshot.snapshot_version, null, img.src.slice(0, 180));
                    }
                });
            });

            els.slideContent.style.opacity = '1';
        }, 120);

        postPreviewState();
        scheduleNextSlide(slide.duration_seconds || snapshot.display_settings?.default_slide_duration_seconds || 25);
    }

    function scheduleNextSlide(durationSec) {
        if (slideTimer) {
            window.clearTimeout(slideTimer);
        }
        const safeMs = Math.max(15, Math.min(90, Number(durationSec) || 25)) * 1000;
        slideTimer = window.setTimeout(() => {
            const paused = isSimEnabled
                ? !previewAutoPlay
                : Boolean(snapshot.display_settings?.playlist_paused);
            const activeSlides = getActivePlaylist();
            if (!paused && lastMode === 'NORMAL' && activeSlides.length > 1) {
                currentSlideIdx = (currentSlideIdx + 1) % activeSlides.length;
                renderCurrentSlide();
            } else {
                scheduleNextSlide(durationSec);
            }
        }, safeMs);
    }

    async function maybePlayAdhanAudio(eventKey, stateStartedAtMs = null) {
        if (isPreviewMode) {
            return;
        }
        const isSimulatedAdhan = isDebugMode && previewSimMode === 'ADHAN';
        if (isDebugMode && previewSimMode !== 'LIVE' && !isSimulatedAdhan) {
            return;
        }
        if (!isSimulatedAdhan && !clock.isClockTrustworthy()) {
            return;
        }
        if (snapshot.prayer_schedule?.rules?.enabled_audio?.adhan_enabled === false) {
            return;
        }

        let remainingDurationSec = ADHAN_BEEP_DURATION_SECONDS;
        if (!isSimulatedAdhan && typeof stateStartedAtMs === 'number' && Number.isFinite(stateStartedAtMs)) {
            const elapsedSec = Math.max(0, (clock.nowMs() - stateStartedAtMs) / 1000);
            remainingDurationSec = ADHAN_BEEP_DURATION_SECONDS - elapsedSec;
            if (remainingDurationSec <= 1) {
                return;
            }
        }

        if (!isSimulatedAdhan && await hasPlayedAudioKey(eventKey)) {
            return;
        }

        const started = await startAdhanBeepAlert(remainingDurationSec);
        if (started) {
            syncAdhanAudioHint(false);
            if (!isSimulatedAdhan) {
                await markAudioKeyPlayed(eventKey);
                client.sendAck('audio_played', snapshot.snapshot_version, eventKey);
            }
        } else {
            adhanPendingEvent = { eventKey, stateStartedAtMs, isSimulatedAdhan };
            syncAdhanAudioHint(true);
            if (!isSimulatedAdhan) {
                client.sendAck('audio_unavailable', snapshot.snapshot_version, eventKey, 'Autoplay blocked');
            }
        }
    }

    function setOverlayVisible(el, visible) {
        if (!el) return;
        el.classList.toggle('hidden', !visible);
        el.classList.toggle('flex', visible);
    }

    function applyModeOverlays(state) {
        setOverlayVisible(els.worshipOverlay, false);
        setOverlayVisible(els.dimOverlay, false);
        setOverlayVisible(els.emergencyOverlay, false);

        if (lastMode === 'ADHAN' && state.mode !== 'ADHAN') {
            stopAdhanBeepAlert();
        }

        if (state.mode === 'EMERGENCY' && state.emergency) {
            els.emergencyTitle.textContent = state.emergency.title;
            els.emergencyBody.textContent = state.emergency.body;
            els.emergencyExpiry.textContent = `${tvLabel('active_until')} ${new Date(state.emergency.ends_at).toLocaleTimeString(activeLocaleTag(), { hour: '2-digit', minute: '2-digit' })}`;
            setOverlayVisible(els.emergencyOverlay, true);
            if (lastMode !== 'EMERGENCY' && !(isDebugMode && previewSimMode !== 'LIVE')) {
                client.sendAck('emergency_displayed', snapshot.snapshot_version, state.emergency.id);
            }
        } else if (state.mode === 'SALAH_DIM' || state.mode === 'JUMUAH_DIM') {
            setOverlayVisible(els.dimOverlay, true);
            const showDimClock = Boolean(snapshot.prayer_schedule?.rules?.show_dim_clock);
            els.dimClock.classList.toggle('hidden', !showDimClock);
            if (showDimClock) {
                els.dimClock.textContent = currentFormattedClock;
            }
        } else if (state.mode === 'PRE_ADHAN') {
            const pName = prayerNameLabel(state.activePrayer);
            els.overlaySubtitle.textContent = tvLabel('pre_adhan_subtitle');
            els.overlayTitle.textContent = `${tvLabel('pre_adhan_title_prefix')} ${pName} ${tvLabel('pre_adhan_title_suffix')}`;
            els.overlayCountdown.textContent = formatCountdown(state.remainingSeconds);
            els.overlayCountdown.classList.remove('hidden');
            els.overlayInstruction.textContent = tvLabel('pre_adhan_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            setOverlayVisible(els.worshipOverlay, true);
        } else if (state.mode === 'ADHAN') {
            const pName = prayerNameLabel(state.activePrayer);
            els.overlaySubtitle.textContent = tvLabel('adhan_subtitle');
            els.overlayTitle.textContent = `${tvLabel('adhan_title_prefix')} ${pName}`;
            els.overlayCountdown.classList.add('hidden');
            els.overlayInstruction.textContent = tvLabel('adhan_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            setOverlayVisible(els.worshipOverlay, true);
            if (lastMode !== 'ADHAN' && state.stateEventKey) {
                maybePlayAdhanAudio(state.stateEventKey, state.stateStartedAtMs ?? null);
            }
        } else if (state.mode === 'IQAMAH') {
            const pName = prayerNameLabel(state.activePrayer);
            els.overlaySubtitle.textContent = `${tvLabel('iqamah_subtitle_prefix')} ${pName}`;
            els.overlayTitle.textContent = '';
            els.overlayCountdown.textContent = formatCountdown(state.remainingSeconds);
            els.overlayCountdown.classList.remove('hidden');
            els.overlayInstruction.textContent = tvLabel('iqamah_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            setOverlayVisible(els.worshipOverlay, true);
        } else if (state.mode === 'JUMUAH_KHUTBAH') {
            els.overlaySubtitle.textContent = tvLabel('khutbah_subtitle');
            els.overlayTitle.textContent = tvLabel('khutbah_title');
            els.overlayCountdown.classList.add('hidden');
            els.overlayInstruction.textContent = tvLabel('khutbah_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            setOverlayVisible(els.worshipOverlay, true);
        }

        lastMode = state.mode;
    }

    function updateClockAndState() {
        const nowMs = clock.nowMs();
        applyThemeAndTimeMode(nowMs);
        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
        const locale = (snapshot.display_settings?.display_language || 'id') === 'en' ? 'en-GB' : 'id-ID';
        const dateObj = new Date(nowMs);

        let currentSecondNum = dateObj.getSeconds();
        try {
            const hmsParts = new Intl.DateTimeFormat('en-GB', {
                timeZone: tz,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
            }).formatToParts(dateObj);
            const rawHour = hmsParts.find((p) => p.type === 'hour')?.value ?? '00';
            const normHour = rawHour === '24' ? '00' : rawHour;
            const rawMin = hmsParts.find((p) => p.type === 'minute')?.value ?? '00';
            const rawSec = hmsParts.find((p) => p.type === 'second')?.value ?? '00';
            currentFormattedClock = `${normHour}:${rawMin}`;
            currentSecondNum = Number(rawSec) || 0;

            const rawGregorian = new Intl.DateTimeFormat(locale, {
                timeZone: tz,
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }).format(dateObj);
            els.gregorianDate.textContent = normalizeIndonesianWeekday(rawGregorian, locale);
        } catch {
            currentFormattedClock = dateObj.toTimeString().slice(0, 5);
        }

        const [hh, mm] = currentFormattedClock.split(':');
        if (els.clockHour && els.clockMinute && hh && mm) {
            els.clockHour.textContent = hh;
            els.clockMinute.textContent = mm;
        } else if (els.clock) {
            els.clock.textContent = currentFormattedClock;
        }
        if (hh && mm) {
            const hourNum = Number(hh) || 0;
            const minuteNum = Number(mm) || 0;
            const hourDeg = ((hourNum % 12) * 30) + (minuteNum * 0.5);
            const minuteDeg = (minuteNum * 6) + (currentSecondNum * 0.1);
            if (els.clockHandHour) {
                els.clockHandHour.setAttribute('transform', `rotate(${hourDeg} 24 24)`);
            }
            if (els.clockHandMinute) {
                els.clockHandMinute.setAttribute('transform', `rotate(${minuteDeg} 24 24)`);
            }
        }

        const cal = snapshot.calendar || {};
        let resolvedHijri = cal.hijri_date || '';
        if (cal.hijri_rollover_policy === 'after_maghrib') {
            const localIsoToday = getLocalIsoDate(nowMs, tz);
            const maghribMs = cal.maghrib_at_utc ? Date.parse(cal.maghrib_at_utc) : NaN;
            if (cal.gregorian_date && localIsoToday !== cal.gregorian_date) {
                resolvedHijri = cal.hijri_date_after_maghrib || cal.hijri_date || '';
            } else if (!Number.isNaN(maghribMs) && nowMs >= maghribMs && cal.hijri_date_after_maghrib) {
                resolvedHijri = cal.hijri_date_after_maghrib;
            } else if (cal.hijri_date_before_maghrib) {
                resolvedHijri = cal.hijri_date_before_maghrib;
            }
        }
        els.hijriDate.textContent = sanitizeHijriDateText(resolvedHijri);

        const rawResolved = resolveClientPrayerState(snapshot, nowMs);
        lastRealMode = rawResolved.mode;
        lastRealPrayer = rawResolved.activePrayer || null;
        const resolved = isSimEnabled ? resolveSimulatedPrayerState(rawResolved, nowMs) : rawResolved;
        renderPrayerRows(resolved);
        applyModeOverlays(resolved);
        syncDebugStatus();

        // Live rollover for time-bound slides (Tarawih / Kuliah Subuh / Buka Bersama / Serambi Booking)
        if (resolved.mode === 'NORMAL') {
            const activeSlides = getActivePlaylist(nowMs);
            const currentSlide = activeSlides[currentSlideIdx];
            const nextSig = computeDynamicSlideSignature(currentSlide, nowMs);
            if (lastActiveSlideSignature !== '' && nextSig !== lastActiveSlideSignature) {
                renderCurrentSlide();
            }
        }
    }

    function stepTicker(nowPerf) {
        const dtSec = lastTickerFrameMs === null ? 0 : Math.min(0.1, Math.max(0, (nowPerf - lastTickerFrameMs) / 1000));
        lastTickerFrameMs = nowPerf;

        const items = snapshot.running_text || [];
        const showTicker = snapshot.display_settings?.show_ticker !== false && items.length > 0;
        if (!showTicker || lastMode !== 'NORMAL') {
            els.tickerTrack.textContent = '';
            els.tickerTrack.dataset.renderedText = '';
            window.requestAnimationFrame(stepTicker);
            return;
        }

        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
            || Boolean(snapshot.display_settings?.ticker_static_mode);

        if (reducedMotion) {
            const intervalMs = Math.max(6, Number(snapshot.display_settings?.ticker_static_interval_seconds || 12)) * 1000;
            if (nowPerf - lastTickerSwapMs >= intervalMs || els.tickerTrack.textContent === '') {
                tickerStaticIdx = tickerStaticIdx % items.length;
                els.tickerTrack.style.transform = 'translateX(0)';
                els.tickerTrack.textContent = items[tickerStaticIdx].text;
                tickerStaticIdx = (tickerStaticIdx + 1) % items.length;
                lastTickerSwapMs = nowPerf;
            }
        } else {
            const separator = String(snapshot.display_settings?.ticker_separator || '•');
            const fullText = items.map((i) => i.text).join(`   ${separator}   `);
            const viewportWidth = els.tickerViewport?.clientWidth || els.footer.clientWidth || 1920;
            if (els.tickerTrack.dataset.renderedText !== fullText) {
                const isFirstRender = !els.tickerTrack.dataset.renderedText;
                els.tickerTrack.dataset.renderedText = fullText;
                els.tickerTrack.textContent = fullText;
                tickerOffset = isFirstRender ? 0 : viewportWidth;
                tickerPauseUntilMs = 0;
            }

            if (nowPerf >= tickerPauseUntilMs) {
                const speedPxPerSec = Math.max(18, Math.min(160, Number(snapshot.display_settings?.ticker_speed_px_per_sec || 55)));
                const widthScale = Math.max(0.25, viewportWidth / 1920);
                tickerOffset -= speedPxPerSec * widthScale * dtSec;
                if (tickerOffset < -els.tickerTrack.scrollWidth - 40 * widthScale) {
                    tickerOffset = viewportWidth;
                    const pauseSec = Math.max(0, Math.min(15, Number(snapshot.display_settings?.ticker_pause_seconds ?? 2)));
                    tickerPauseUntilMs = pauseSec > 0 ? nowPerf + pauseSec * 1000 : 0;
                }
            }

            els.tickerTrack.style.transform = `translateX(${tickerOffset}px)`;
        }

        window.requestAnimationFrame(stepTicker);
    }

    async function pollSnapshot(force = false) {
        if (isFetchingSnapshot && !force) {
            return;
        }
        isFetchingSnapshot = true;
        try {
            const latest = await client.fetchSnapshot();
            if (!latest) return;

            const previousSlides = getActivePlaylist();
            const previousSlideKey = previousSlides[currentSlideIdx]?.slide_key || '';

            clock.sync(latest.server_now);
            const versionChanged = latest.snapshot_version !== snapshot.snapshot_version;
            const checksumChanged = String(latest.checksum ?? '') !== lastChecksum;
            const newEmergencyKey = latest.emergency_override ? `${latest.emergency_override.id}` : '';
            const emergencyChanged = newEmergencyKey !== lastEmergencyKey;
            const newSkipNonce = Number(latest.display_settings?.skip_nonce ?? 0);
            const skipTriggered = newSkipNonce > lastSkipNonce;
            const newLocalDate = String(latest.prayer_schedule?.local_date ?? '');
            const newDebugPlaylistSig = isDebugMode
                ? JSON.stringify((latest.playlist || []).map((s) => `${s.slide_key}:${s.debug_hidden ? 1 : 0}`))
                : '';
            const debugPlaylistChanged = isDebugMode && newDebugPlaylistSig !== lastDebugPlaylistSig;

            snapshot = latest;
            lastChecksum = String(snapshot.checksum ?? '');
            lastEmergencyKey = newEmergencyKey;
            lastLocalDate = newLocalDate;
            lastDebugPlaylistSig = newDebugPlaylistSig;

            await saveSnapshot(snapshot);
            precacheMediaUrls(collectMediaUrls(snapshot));
            applyMosqueHeader();
            updateClockAndState();

            const activeSlides = getActivePlaylist();
            if (skipTriggered && activeSlides.length > 1) {
                lastSkipNonce = newSkipNonce;
                currentSlideIdx = (currentSlideIdx + 1) % activeSlides.length;
                renderCurrentSlide();
            } else if (versionChanged || checksumChanged || emergencyChanged || debugPlaylistChanged) {
                lastSkipNonce = newSkipNonce;
                if (isDebugMode && previousSlideKey) {
                    const preservedIdx = activeSlides.findIndex((s) => s.slide_key === previousSlideKey);
                    if (preservedIdx >= 0) {
                        currentSlideIdx = preservedIdx;
                    }
                }
                if (currentSlideIdx >= activeSlides.length) {
                    currentSlideIdx = 0;
                }
                renderCurrentSlide();
                if (!isPublicMode) {
                    client.sendAck('snapshot_activated', snapshot.snapshot_version);
                }
            }
        } catch {
            // Stay safely on last valid cached snapshot during network outage
        } finally {
            isFetchingSnapshot = false;
        }
    }

    async function pollVersion() {
        if (!versionUrl) {
            return;
        }
        try {
            const res = await fetch(versionUrl, {
                credentials: isPublicMode ? 'omit' : 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!res.ok) {
                return;
            }
            const meta = await res.json();
            if (meta.server_now) {
                clock.sync(meta.server_now);
            }
            const changed = String(meta.snapshot_version ?? '') !== String(snapshot.snapshot_version ?? '')
                || String(meta.checksum ?? '') !== lastChecksum
                || Number(meta.skip_nonce ?? 0) > lastSkipNonce
                || (meta.emergency_key ? String(meta.emergency_key).split(':')[0] : '') !== lastEmergencyKey
                || (meta.local_date && String(meta.local_date) !== lastLocalDate);

            if (changed) {
                await pollSnapshot(true);
            }
        } catch {
            // Silent retry on next interval
        }
    }

    async function sendHeartbeatLoop() {
        if (isPublicMode) {
            return;
        }
        const res = await client.sendHeartbeat({
            last_snapshot_version: snapshot.snapshot_version,
            current_prayer_state: isDebugMode ? lastRealMode : lastMode,
            clock_offset_ms: clock.offsetMs(),
        });
        if (res?.server_now) {
            clock.sync(res.server_now);
        }
    }

    // Protected diagnostics key sequence (paired kiosk mode only)
    let holdTimer = null;
    window.addEventListener('keydown', (e) => {
        if (!root.dataset.diagnosticsUrl) {
            return;
        }
        if ((e.ctrlKey && e.shiftKey && e.key.toLowerCase() === 'd') || (e.altKey && e.key.toLowerCase() === 'd')) {
            window.location.href = root.dataset.diagnosticsUrl;
        }
        if (e.key === 'Enter' && !holdTimer) {
            holdTimer = window.setTimeout(() => {
                window.location.href = root.dataset.diagnosticsUrl;
            }, 5000);
        }
    });
    window.addEventListener('keyup', (e) => {
        if (e.key === 'Enter' && holdTimer) {
            window.clearTimeout(holdTimer);
            holdTimer = null;
        }
    });

    if (isPreviewMode) {
        window.addEventListener('message', (event) => {
            if (event.origin !== window.location.origin) {
                return;
            }
            const data = event.data;
            if (!data || data.type !== 'mdis:preview_cmd') {
                return;
            }

            if (data.cmd === 'setSimMode' && typeof data.value === 'string') {
                previewSimMode = data.value;
                previewSimStartMs = performance.now();
                updateClockAndState();
                postPreviewState();
            } else if (data.cmd === 'setTheme' && ALLOWED_THEMES.has(String(data.value))) {
                snapshot.display_settings = snapshot.display_settings || {};
                snapshot.display_settings.theme = String(data.value);
                applyThemeAndTimeMode();
                postPreviewState();
            } else if (data.cmd === 'setTimeMode' && ['auto', 'day', 'night'].includes(String(data.value))) {
                snapshot.display_settings = snapshot.display_settings || {};
                snapshot.display_settings.time_mode = String(data.value);
                snapshot.display_settings.auto_night_mode = String(data.value) === 'auto';
                applyThemeAndTimeMode();
                postPreviewState();
            } else if (data.cmd === 'nextSlide') {
                const activeSlides = getActivePlaylist();
                if (activeSlides.length > 0) {
                    currentSlideIdx = (currentSlideIdx + 1) % activeSlides.length;
                    renderCurrentSlide();
                }
            } else if (data.cmd === 'prevSlide') {
                const activeSlides = getActivePlaylist();
                if (activeSlides.length > 0) {
                    currentSlideIdx = (currentSlideIdx - 1 + activeSlides.length) % activeSlides.length;
                    renderCurrentSlide();
                }
            } else if (data.cmd === 'goToSlide') {
                const activeSlides = getActivePlaylist();
                const idx = Number(data.value);
                if (activeSlides.length > 0 && Number.isInteger(idx) && idx >= 0 && idx < activeSlides.length) {
                    currentSlideIdx = idx;
                    renderCurrentSlide();
                }
            } else if (data.cmd === 'setAutoPlay') {
                previewAutoPlay = Boolean(data.value);
                const activeSlides = getActivePlaylist();
                const active = activeSlides[currentSlideIdx];
                scheduleNextSlide(active?.duration_seconds || snapshot.display_settings?.default_slide_duration_seconds || 25);
                postPreviewState();
            } else if (data.cmd === 'requestState') {
                postPreviewState();
            }
        });

        applyMosqueHeader();
        renderCurrentSlide();
        updateClockAndState();
        postPreviewState();

        window.setInterval(updateClockAndState, 1000);
        window.requestAnimationFrame(stepTicker);
        return;
    }

    // Instant cross-tab update when admin publishes in the same browser
    if (typeof BroadcastChannel !== 'undefined') {
        const channel = new BroadcastChannel('mdis_display_updates');
        channel.addEventListener('message', (event) => {
            if (event.data?.type === 'snapshot_published') {
                pollSnapshot(true);
            }
        });
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            pollVersion();
        }
    });

    window.addEventListener('online', () => {
        pollSnapshot(true);
        sendHeartbeatLoop();
    });

    // Unlock shared AudioContext on first interaction and retry pending Adhan beep if autoplay was blocked
    const onFirstAudioGesture = () => {
        unlockSharedAudio();
        if (adhanPendingEvent && lastMode === 'ADHAN') {
            const pending = adhanPendingEvent;
            adhanPendingEvent = null;
            maybePlayAdhanAudio(pending.eventKey, pending.stateStartedAtMs);
        }
    };
    window.addEventListener('pointerdown', onFirstAudioGesture, { passive: true });
    window.addEventListener('keydown', onFirstAudioGesture, { passive: true });
    if (els.adhanAudioHint) {
        els.adhanAudioHint.addEventListener('click', () => {
            unlockSharedAudio();
            if (adhanPendingEvent) {
                const pending = adhanPendingEvent;
                adhanPendingEvent = null;
                maybePlayAdhanAudio(pending.eventKey, pending.stateStartedAtMs);
            }
        });
    }

    initDebugPanel();
    applyMosqueHeader();
    precacheMediaUrls(collectMediaUrls(snapshot));
    renderCurrentSlide();
    updateClockAndState();
    if (!isPublicMode) {
        client.sendAck('snapshot_activated', snapshot.snapshot_version);
    }

    window.setInterval(updateClockAndState, 1000);
    window.setInterval(pollVersion, 2000);
    window.setInterval(pollSnapshot, 30000);
    window.setInterval(sendHeartbeatLoop, 60000);
    window.requestAnimationFrame(stepTicker);
}

document.addEventListener('DOMContentLoaded', () => {
    initTvPlayer();
});

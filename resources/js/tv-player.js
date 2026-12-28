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

const PRAYER_DISPLAY_ORDER = ['imsak', 'subuh', 'syuruq', 'dzuhur', 'ashar', 'maghrib', 'isya'];

const DEFAULT_SLIDE_LABELS_ID = {
    friday_schedule: 'Jadwal Sholat Jumat',
    finance_balance: 'Rekap Saldo',
    finance_summary: 'Laporan Keuangan',
    kultum_malam_ahad: 'Kultum Malam Ahad',
    kultum_jumat_pagi: 'Kultum Jumat Pagi',
    phbi_countdown: 'Menuju Hari Besar Islam',
    gallery: 'Poster 3:4 & Galeri',
    ramadan_tarawih: 'Penceramah Tarawih Ramadhan',
    ramadan_kuliah_subuh: 'Kuliah Subuh Ramadhan',
    ramadan_buka_bersama: 'Buka Bersama Jumat Ramadhan',
    serambi_booking: 'Informasi Serambi Masjid',
};

const ALLOWED_THEMES = new Set(['sky', 'navy', 'paper', 'nusantara', 'walnut']);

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

const DEFAULT_ADAB_ITEMS_ID = [
    'Datang lebih awal',
    'Matikan handphone',
    'Jaga kebersihan',
    'Berpakaian sopan',
];

const DEFAULT_QUOTES_ID = [
    { text: 'Sesungguhnya, hanya dengan mengingat Allah hati menjadi tenang.', source: 'QS. Ar-Ra’d: 28' },
    { text: 'Dirikanlah shalat untuk mengingat-Ku.', source: 'QS. Thaha: 14' },
    { text: 'Sesungguhnya shalat itu mencegah dari perbuatan keji dan mungkar.', source: 'QS. Al-‘Ankabut: 45' },
    { text: 'Sebaik-baik manusia adalah yang paling bermanfaat bagi manusia lain.', source: 'HR. Ahmad & Ath-Thabrani' },
    { text: 'Kebersihan adalah sebagian dari iman.', source: 'HR. Muslim' },
    { text: 'Shalat berjamaah lebih utama dua puluh tujuh derajat daripada shalat sendirian.', source: 'HR. Bukhari & Muslim' },
];

function resolveAdabIconSvg(label, index) {
    const t = String(label ?? '').toLowerCase();

    // 1. Phone off / silent
    if (/hp|handphone|ponsel|telepon|senyap|silent|phone/.test(t) || (index === 1 && !/awal|bersih|pakai|sopan/.test(t))) {
        return `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="7" y="3" width="10" height="18" rx="2.2" fill="currentColor" fill-opacity="0.12"></rect>
                <line x1="11" y1="17.5" x2="13" y2="17.5"></line>
                <line x1="4" y1="4" x2="20" y2="20" stroke-width="2.1"></line>
            </svg>
        `;
    }

    // 2. Cleanliness / sparkles
    if (/bersih|sampah|wudhu|suci|clean/.test(t) || (index === 2 && !/awal|hp|pakai|sopan/.test(t))) {
        return `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3.5 13.9 8.6 19 10.5 13.9 12.4 12 17.5 10.1 12.4 5 10.5 10.1 8.6 12 3.5Z" fill="currentColor" fill-opacity="0.14"></path>
                <path d="M18.5 15.5 19.3 17.7 21.5 18.5 19.3 19.3 18.5 21.5 17.7 19.3 15.5 18.5 17.7 17.7 18.5 15.5Z"></path>
                <circle cx="5.5" cy="18" r="1.2" fill="currentColor" stroke="none"></circle>
            </svg>
        `;
    }

    // 3. Modest attire / neat clothing
    if (/pakai|sopan|aurat|baju|busana|rapi|attire|dress/.test(t) || (index === 3 && !/awal|hp|bersih/.test(t))) {
        return `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M8.5 4.5 5 6.8 3.5 11.2 6.8 12.4 7.5 10.2V19.5H16.5V10.2L17.2 12.4 20.5 11.2 19 6.8 15.5 4.5" fill="currentColor" fill-opacity="0.12"></path>
                <path d="M8.5 4.5a3.5 3.5 0 0 0 7 0"></path>
                <line x1="12" y1="8.2" x2="12" y2="12.5"></line>
            </svg>
        `;
    }

    // 0. Come early / clock
    return `
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12.5" r="8.2" fill="currentColor" fill-opacity="0.12"></circle>
            <polyline points="12 8 12 12.5 15.2 14.5"></polyline>
            <line x1="9.5" y1="2.5" x2="14.5" y2="2.5"></line>
        </svg>
    `;
}

const DEFAULT_TV_LABELS_ID = {
    next_prayer: 'Sholat Berikutnya',
    prayer_schedule_title: 'Jadwal shalat',
    countdown_prefix: 'Menuju azan',
    info_panel_title: 'Informasi masjid',
    ticker_badge: 'Info terkini',
    cash_balance_title: 'Saldo kas masjid',
    cash_as_of_prefix: 'Per',
    cash_income_period: 'Pemasukan bulan ini',
    weather_humidity: 'Kelembapan',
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
    phbi_label: 'Peringatan Hari Besar Islam',
    today: 'Hari Ini',
    days_remaining: 'Hari Lagi',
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

function formatAdabTwoLines(text) {
    const clean = String(text ?? '').trim();
    const parts = clean.split(/\s+/);
    if (parts.length <= 1) {
        return escapeHtml(clean);
    }
    const first = parts[0];
    const rest = parts.slice(1).join(' ');
    return `${escapeHtml(first)}<br>${escapeHtml(rest)}`;
}

function resolveTimezoneAbbr(tz) {
    if (tz === 'Asia/Makassar') return 'WITA';
    if (tz === 'Asia/Jayapura') return 'WIT';
    return 'WIB';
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
    let slideTransitionTimer = null;
    let slideTransitionCount = 0;
    let quoteTimer = null;
    let quoteTransitionTimer = null;
    let currentQuoteIdx = 0;
    let lastQuotesSignature = '';
    const ARCH_TRANSITION_MS = 2400;
    const ARCH_OVERLAP_LEAD_SEC = 2.2;
    let archImageUrls = [];
    let lastArchImagesSig = '';
    let currentArchIdx = 0;
    let archCycleTimer = null;
    let archTransitionTimer = null;
    let archTransitionCleanupFn = null;
    let archTransitionStartedAtMs = 0;
    let archTransitionDurationMs = 0;
    let archTransitionRemainingMs = 0;
    let archSwapToken = 0;
    let archPausedByOverlay = false;
    let archPanStartedAtMs = 0;
    let archCurrentDurationMs = 18000;
    let archRemainingMsOnPause = 0;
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
        main: document.getElementById('tvMain'),
        logoWrap: document.getElementById('tvLogoWrap'),
        logoImg: document.getElementById('tvLogoImg'),
        mosqueName: document.getElementById('tvMosqueName'),
        mosqueContact: document.getElementById('tvMosqueContact'),
        clock: document.getElementById('tvClock'),
        clockHour: document.getElementById('tvClockHour'),
        clockMinute: document.getElementById('tvClockMinute'),
        clockSecond: document.getElementById('tvClockSecond'),
        gregorianDate: document.getElementById('tvGregorianDate'),
        hijriDate: document.getElementById('tvHijriDate'),
        cashWidget: document.getElementById('tvCashWidget'),
        cashTitle: document.getElementById('tvCashTitle'),
        cashAmount: document.getElementById('tvCashAmount'),
        cashAsOf: document.getElementById('tvCashAsOf'),
        cashIncomeLabel: document.getElementById('tvCashIncomeLabel'),
        cashIncome: document.getElementById('tvCashIncome'),
        cashExpenseLabel: document.getElementById('tvCashExpenseLabel'),
        cashExpense: document.getElementById('tvCashExpense'),
        quoteBlock: document.getElementById('tvQuoteBlock'),
        quoteStage: document.getElementById('tvQuoteStage'),
        quoteText: document.getElementById('tvQuoteText'),
        quoteSource: document.getElementById('tvQuoteSource'),
        quoteDots: document.getElementById('tvQuoteDots'),
        weatherWidget: document.getElementById('tvWeatherWidget'),
        weatherTemp: document.getElementById('tvWeatherTemp'),
        weatherCondition: document.getElementById('tvWeatherCondition'),
        weatherHumidity: document.getElementById('tvWeatherHumidity'),
        prayerScheduleTitle: document.getElementById('tvPrayerScheduleTitle'),
        prayerLocation: document.getElementById('tvPrayerLocation'),
        countdownCard: document.getElementById('tvCountdownCard'),
        nextPrayerLabel: document.getElementById('tvNextPrayerLabel'),
        nextPrayerName: document.getElementById('tvNextPrayerName'),
        nextPrayerCountdown: document.getElementById('tvNextPrayerCountdown'),
        adabList: document.getElementById('tvAdabList'),
        archStage: document.getElementById('tvArchStage'),
        archTrack: document.getElementById('tvArchTrack'),
        archDots: document.getElementById('tvArchDots'),
        archImg: document.getElementById('tvArchImg'),
        infoHeaderTitle: document.getElementById('tvInfoHeaderTitle'),
        slideDots: document.getElementById('tvSlideDots'),
        slideContent: document.getElementById('tvSlideContent'),
        footer: document.getElementById('tvFooter'),
        tickerBadge: document.getElementById('tvTickerBadge'),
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

    const ADHAN_PRE_ALERT_LEAD_SECONDS = 10;
    const ADHAN_BEEP_DURATION_SECONDS = 10;
    const ADHAN_BEEP_CYCLE_MS = 1000;
    const ADHAN_BEEP_FREQ_HZ = 880;
    let sharedAudioCtx = null;
    let adhanBeepInterval = null;
    let adhanBeepStopTimer = null;
    let adhanActiveGainNodes = [];
    let adhanPendingEvent = null;
    let isManualAdhanTest = false;
    const triggeredAdhanAlertKeys = new Set();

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
        els.debugAudioTest.textContent = active ? 'Hentikan Tes Bunyi Pra-Adzan' : 'Tes Bunyi Pra-Adzan (10 dtk)';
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
        isManualAdhanTest = false;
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
        playSingleTone(ctx, 0, 0.16);
        playSingleTone(ctx, 0.28, 0.16);
    }

    async function startAdhanBeepAlert(durationSec = ADHAN_BEEP_DURATION_SECONDS, options = {}) {
        const safeDurationMs = Math.max(800, Math.min(ADHAN_BEEP_DURATION_SECONDS * 1000, Math.round(durationSec * 1000)));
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

        isManualAdhanTest = Boolean(options.manual);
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
        if (Array.isArray(snap.mosque?.arch_image_urls) && snap.mosque.arch_image_urls.length > 0) {
            for (const url of snap.mosque.arch_image_urls) {
                if (url) urls.push(url);
            }
        } else if (snap.mosque?.arch_image_url) {
            urls.push(snap.mosque.arch_image_url);
        }
        for (const slide of snap.playlist || []) {
            if (slide.data?.media_url) urls.push(slide.data.media_url);
        }
        return urls;
    }

    function applyThemeAndTimeMode(nowMs = clock.nowMs()) {
        const rawTheme = String(snapshot.display_settings?.theme || 'sky');
        const safeTheme = ALLOWED_THEMES.has(rawTheme) ? rawTheme : 'sky';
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
        const pxUnit = uPx / 19.2;
        const uValue = `${uPx.toFixed(3)}px`;
        const pxValue = `${pxUnit.toFixed(4)}px`;

        for (const target of [root, els.worshipOverlay, els.dimOverlay, els.emergencyOverlay]) {
            if (!target) continue;
            target.style.setProperty('--tv-u', uValue);
            target.style.setProperty('--tv-px', pxValue);
        }
    }

    function getDefaultArchUrl() {
        return els.archImg?.dataset.defaultArchUrl
            || els.archStage?.querySelector('img[data-default-arch-url]')?.dataset.defaultArchUrl
            || `${window.location.origin}/assets/image/masjid-lama.jpg`;
    }

    function normalizeArchUrl(rawUrl, defaultArchUrl) {
        const trimmed = String(rawUrl || '').trim();
        if (!trimmed) {
            return '';
        }
        // Guard against stale cross-origin CLI APP_URL on static /assets/image/* assets
        if (/\/assets\/image\/[^/?#]+$/i.test(trimmed)) {
            try {
                const parsed = new URL(trimmed, window.location.origin);
                if (parsed.origin !== window.location.origin) {
                    return `${window.location.origin}${parsed.pathname}`;
                }
            } catch {
                return defaultArchUrl;
            }
        }
        return trimmed;
    }

    function resolveArchImageList() {
        const m = snapshot.mosque || {};
        const defaultArchUrl = getDefaultArchUrl();
        const rawList = Array.isArray(m.arch_image_urls) && m.arch_image_urls.length > 0
            ? m.arch_image_urls
            : (m.arch_image_url ? [m.arch_image_url] : [defaultArchUrl]);

        const seen = new Set();
        const result = [];
        for (const candidate of rawList) {
            const resolved = normalizeArchUrl(candidate, defaultArchUrl);
            if (resolved && !seen.has(resolved)) {
                seen.add(resolved);
                result.push(resolved);
            }
        }
        return result.length > 0 ? result : [defaultArchUrl];
    }

    function computeArchPanConfig(img, isMulti) {
        const stageW = els.archStage?.clientWidth || 209;
        const stageH = els.archStage?.clientHeight || 960;
        const stageRatio = stageW / Math.max(1, stageH);
        const natW = img?.naturalWidth || 1600;
        const natH = img?.naturalHeight || 1183;
        const imgRatio = natW / Math.max(1, natH);

        if (imgRatio <= stageRatio * 1.04) {
            return {
                mode: 'kenburns',
                panMaxPct: 0,
                durationSec: 18,
            };
        }

        // Exact % of the image's own rendered width to glide from left edge (0%) to right edge,
        // keeping a +0.35% safety cushion so sub-pixel rounding never shows a 1px seam
        const rawPanPct = -((1 - (stageRatio / imgRatio)) * 100);
        const panMaxPct = Math.min(0, Number((rawPanPct + 0.35).toFixed(3)));
        const baseSweepSec = Math.round(Math.min(24, Math.max(15, 11 + imgRatio * 5)));
        const multiSweepSec = baseSweepSec + 2;

        return {
            mode: isMulti ? 'sweep' : 'pingpong',
            panMaxPct,
            durationSec: isMulti ? multiSweepSec : baseSweepSec * 2,
        };
    }

    function renderArchDots(total, activeIdx, durationSec) {
        if (els.archStage) {
            els.archStage.classList.toggle('tv-arch-has-multi', total > 1);
        }
        if (!els.archDots) {
            return;
        }
        if (total <= 1) {
            els.archDots.innerHTML = '';
            return;
        }
        const maxDots = Math.min(total, 6);
        const start = total > maxDots
            ? Math.max(0, Math.min(total - maxDots, activeIdx - Math.floor(maxDots / 2)))
            : 0;
        const html = [];
        for (let i = start; i < start + maxDots; i += 1) {
            const activeStyle = i === activeIdx
                ? ` style="--arch-dot-duration: ${durationSec}s;"`
                : '';
            html.push(`<span class="tv-arch-dot ${i === activeIdx ? 'is-active' : ''}"${activeStyle}></span>`);
        }
        els.archDots.innerHTML = html.join('');
    }

    function applyArchImagePan(img, isMulti, delaySec = 0) {
        const cfg = computeArchPanConfig(img, isMulti);
        img.style.setProperty('--arch-pan-max', `${cfg.panMaxPct}%`);
        img.style.setProperty('--arch-pan-duration', `${cfg.durationSec}s`);
        img.style.setProperty('--arch-pan-delay', `${delaySec}s`);
        img.classList.remove('tv-arch-anim-sweep', 'tv-arch-anim-pingpong', 'tv-arch-anim-kenburns');
        void img.offsetWidth;
        img.classList.add(`tv-arch-anim-${cfg.mode}`);
        return cfg;
    }

    function refreshActiveArchPanBounds() {
        if (!els.archImg || !els.archStage || !els.archImg.naturalWidth) {
            return;
        }
        const cfg = computeArchPanConfig(els.archImg, archImageUrls.length > 1);
        els.archImg.style.setProperty('--arch-pan-max', `${cfg.panMaxPct}%`);
    }

    function scheduleNextArchSwap(delayMs) {
        if (archCycleTimer) {
            window.clearTimeout(archCycleTimer);
            archCycleTimer = null;
        }
        if (archImageUrls.length <= 1) {
            return;
        }
        const safeMs = Math.max(1500, Math.round(delayMs));
        archCurrentDurationMs = safeMs;
        archPanStartedAtMs = performance.now();

        if (archPausedByOverlay) {
            archRemainingMsOnPause = safeMs;
            return;
        }

        archCycleTimer = window.setTimeout(() => {
            archCycleTimer = null;
            advanceArchSlide();
        }, safeMs);
    }

    function scheduleArchTransitionCleanup(delayMs, cleanupFn) {
        if (archTransitionTimer) {
            window.clearTimeout(archTransitionTimer);
            archTransitionTimer = null;
        }
        const safeMs = Math.max(150, Math.round(delayMs));
        archTransitionCleanupFn = cleanupFn;
        archTransitionDurationMs = safeMs;
        archTransitionStartedAtMs = performance.now();

        if (archPausedByOverlay) {
            archTransitionRemainingMs = safeMs;
            return;
        }

        archTransitionRemainingMs = 0;
        archTransitionTimer = window.setTimeout(() => {
            archTransitionTimer = null;
            const fn = archTransitionCleanupFn;
            archTransitionCleanupFn = null;
            archTransitionDurationMs = 0;
            if (typeof fn === 'function') {
                fn();
            }
        }, safeMs);
    }

    function clearArchTransitionCleanup() {
        if (archTransitionTimer) {
            window.clearTimeout(archTransitionTimer);
            archTransitionTimer = null;
        }
        archTransitionCleanupFn = null;
        archTransitionDurationMs = 0;
        archTransitionRemainingMs = 0;
    }

    function preloadArchImage(url) {
        return new Promise((resolve) => {
            const img = new Image();
            let settled = false;
            const finish = (ok) => {
                if (settled) return;
                settled = true;
                window.clearTimeout(timeoutId);
                resolve({ ok, img });
            };
            const timeoutId = window.setTimeout(() => finish(true), 2500);
            img.onload = () => {
                if (typeof img.decode === 'function') {
                    img.decode().then(() => finish(true)).catch(() => finish(true));
                } else {
                    finish(true);
                }
            };
            img.onerror = () => finish(false);
            img.src = url;
        });
    }

    async function advanceArchSlide() {
        if (!els.archTrack || archImageUrls.length <= 1 || archPausedByOverlay || lastMode !== 'NORMAL') {
            return;
        }

        const token = ++archSwapToken;
        const nextIdx = (currentArchIdx + 1) % archImageUrls.length;
        const nextUrl = archImageUrls[nextIdx];
        const defaultArchUrl = getDefaultArchUrl();

        const loaded = await preloadArchImage(nextUrl);
        if (token !== archSwapToken) {
            return;
        }

        const effectiveUrl = loaded.ok ? nextUrl : defaultArchUrl;
        const nextSlide = document.createElement('div');
        nextSlide.className = 'tv-arch-slide is-entering';
        nextSlide.dataset.archSlide = String(nextIdx);

        const nextImg = document.createElement('img');
        nextImg.className = 'tv-arch-img';
        nextImg.alt = String(snapshot.mosque?.name || 'Masjid');
        nextImg.dataset.defaultArchUrl = defaultArchUrl;
        nextImg.dataset.loadedUrl = effectiveUrl;
        nextImg.src = effectiveUrl;

        const existingSlides = Array.from(els.archTrack.querySelectorAll('.tv-arch-slide'));
        for (const slide of existingSlides) {
            const oldImg = slide.querySelector('#tvArchImg');
            if (oldImg) {
                oldImg.removeAttribute('id');
            }
            slide.classList.remove('is-active', 'is-entering');
            slide.classList.add('is-leaving');
        }

        nextImg.id = 'tvArchImg';
        els.archImg = nextImg;
        nextSlide.appendChild(nextImg);
        els.archTrack.appendChild(nextSlide);

        let panStarted = false;
        const startPanAndSchedule = () => {
            if (panStarted || token !== archSwapToken) {
                return;
            }
            panStarted = true;
            const cfg = applyArchImagePan(nextImg, archImageUrls.length > 1, 0);
            const effectiveCycleSec = Number(Math.max(4, cfg.durationSec - ARCH_OVERLAP_LEAD_SEC).toFixed(2));
            renderArchDots(archImageUrls.length, nextIdx, effectiveCycleSec);
            scheduleNextArchSwap(effectiveCycleSec * 1000);
        };

        if (nextImg.complete && nextImg.naturalWidth > 0) {
            startPanAndSchedule();
        } else {
            nextImg.addEventListener('load', startPanAndSchedule, { once: true });
            nextImg.addEventListener('error', () => {
                if (nextImg.dataset.fallbackApplied === '1') {
                    startPanAndSchedule();
                    return;
                }
                nextImg.dataset.fallbackApplied = '1';
                nextImg.src = defaultArchUrl;
            }, { once: true });
        }

        currentArchIdx = nextIdx;

        scheduleArchTransitionCleanup(ARCH_TRANSITION_MS + 80, () => {
            if (token !== archSwapToken || !els.archTrack) {
                return;
            }
            for (const slide of els.archTrack.querySelectorAll('.tv-arch-slide.is-leaving')) {
                slide.remove();
            }
            nextSlide.classList.remove('is-entering');
            nextSlide.classList.add('is-active');
        });
    }

    function setArchCarouselPaused(paused) {
        const shouldPause = Boolean(paused);
        if (shouldPause === archPausedByOverlay) {
            return;
        }
        archPausedByOverlay = shouldPause;

        if (els.archStage) {
            els.archStage.classList.toggle('tv-arch-stage-paused', shouldPause);
        }

        if (shouldPause) {
            if (archCycleTimer) {
                window.clearTimeout(archCycleTimer);
                archCycleTimer = null;
            }
            const elapsed = Math.max(0, performance.now() - archPanStartedAtMs);
            archRemainingMsOnPause = Math.max(1500, archCurrentDurationMs - elapsed);

            if (archTransitionTimer && archTransitionCleanupFn) {
                window.clearTimeout(archTransitionTimer);
                archTransitionTimer = null;
                const transElapsed = Math.max(0, performance.now() - archTransitionStartedAtMs);
                archTransitionRemainingMs = Math.max(150, archTransitionDurationMs - transElapsed);
            }
        } else {
            if (archTransitionCleanupFn) {
                const cleanupResumeMs = archTransitionRemainingMs > 0 ? archTransitionRemainingMs : (ARCH_TRANSITION_MS + 80);
                scheduleArchTransitionCleanup(cleanupResumeMs, archTransitionCleanupFn);
            }
            if (archImageUrls.length > 1) {
                const resumeMs = archRemainingMsOnPause > 0 ? archRemainingMsOnPause : archCurrentDurationMs;
                archRemainingMsOnPause = 0;
                scheduleNextArchSwap(resumeMs);
            }
        }
    }

    function syncArchCarousel() {
        if (!els.archTrack) {
            return;
        }

        const nextList = resolveArchImageList();
        const sig = JSON.stringify(nextList);
        if (sig === lastArchImagesSig) {
            return;
        }

        lastArchImagesSig = sig;
        archImageUrls = nextList;
        currentArchIdx = 0;
        const token = ++archSwapToken;

        if (archCycleTimer) {
            window.clearTimeout(archCycleTimer);
            archCycleTimer = null;
        }
        clearArchTransitionCleanup();

        const defaultArchUrl = getDefaultArchUrl();
        const firstUrl = archImageUrls[0];
        const mosqueAlt = String(snapshot.mosque?.name || 'Masjid');

        let activeSlide = els.archTrack.querySelector('.tv-arch-slide.is-active');
        const allSlides = Array.from(els.archTrack.querySelectorAll('.tv-arch-slide'));
        if (!activeSlide || allSlides.length > 1) {
            els.archTrack.innerHTML = '';
            activeSlide = document.createElement('div');
            activeSlide.className = 'tv-arch-slide is-active';
            activeSlide.dataset.archSlide = '0';
            const freshImg = document.createElement('img');
            freshImg.id = 'tvArchImg';
            freshImg.className = 'tv-arch-img';
            freshImg.alt = mosqueAlt;
            freshImg.dataset.defaultArchUrl = defaultArchUrl;
            activeSlide.appendChild(freshImg);
            els.archTrack.appendChild(activeSlide);
            els.archImg = freshImg;
        } else {
            els.archImg = activeSlide.querySelector('img') || els.archImg;
        }

        const img = els.archImg;
        if (!img) {
            return;
        }

        img.alt = mosqueAlt;
        img.dataset.defaultArchUrl = defaultArchUrl;
        img.dataset.fallbackApplied = '';

        let initialActivated = false;
        const activateInitial = () => {
            if (initialActivated || token !== archSwapToken) {
                return;
            }
            initialActivated = true;
            const isMulti = archImageUrls.length > 1;
            const cfg = applyArchImagePan(img, isMulti, 0);
            const effectiveCycleSec = isMulti
                ? Number(Math.max(4, cfg.durationSec - ARCH_OVERLAP_LEAD_SEC).toFixed(2))
                : cfg.durationSec;
            renderArchDots(archImageUrls.length, 0, effectiveCycleSec);
            if (isMulti) {
                scheduleNextArchSwap(effectiveCycleSec * 1000);
                // Warm the second image in memory so the first slide-swap is instantaneous
                preloadArchImage(archImageUrls[1]);
            }
        };

        if (img.dataset.loadedUrl === firstUrl && img.complete && img.naturalWidth > 0) {
            activateInitial();
            return;
        }

        img.dataset.loadedUrl = firstUrl;
        img.onerror = () => {
            if (img.dataset.fallbackApplied === '1') {
                return;
            }
            img.dataset.fallbackApplied = '1';
            img.src = defaultArchUrl;
        };

        if (img.getAttribute('src') === firstUrl) {
            if (img.complete && img.naturalWidth > 0) {
                activateInitial();
            } else {
                img.addEventListener('load', activateInitial, { once: true });
            }
        } else {
            img.addEventListener('load', activateInitial, { once: true });
            img.src = firstUrl;
            if (img.complete && img.naturalWidth > 0) {
                img.removeEventListener('load', activateInitial);
                activateInitial();
            }
        }
    }

    syncViewportUnit();
    window.addEventListener('resize', () => {
        syncViewportUnit();
        refreshActiveArchPanBounds();
    });
    window.addEventListener('orientationchange', () => {
        syncViewportUnit();
        refreshActiveArchPanBounds();
    });

    function renderCashWidget() {
        if (!els.cashWidget) return;
        const showCash = snapshot.display_settings?.show_cash_widget !== false;
        const cash = snapshot.cash_widget || {};

        if (!showCash) {
            els.cashWidget.classList.add('hidden');
            return;
        }

        els.cashWidget.classList.remove('hidden');
        if (els.cashTitle) {
            els.cashTitle.textContent = tvLabel('cash_balance_title');
        }
        if (els.cashIncomeLabel) {
            els.cashIncomeLabel.textContent = tvLabel('cash_income_period');
        }
        if (els.cashExpenseLabel) {
            els.cashExpenseLabel.textContent = tvLabel('expense');
        }

        if (!cash.available) {
            if (els.cashAmount) {
                els.cashAmount.textContent = 'Rp 0';
                els.cashAmount.classList.remove('tv-cash-amount-md', 'tv-cash-amount-sm');
            }
            if (els.cashAsOf) {
                els.cashAsOf.textContent = tvLabel('no_entries');
            }
            if (els.cashIncome) els.cashIncome.textContent = '+0';
            if (els.cashExpense) els.cashExpense.textContent = '−0';
            return;
        }

        const amountText = String(cash.closing_balance || 'Rp 0');
        if (els.cashAmount) {
            els.cashAmount.textContent = amountText;
            els.cashAmount.classList.toggle('tv-cash-amount-md', amountText.length >= 14 && amountText.length < 17);
            els.cashAmount.classList.toggle('tv-cash-amount-sm', amountText.length >= 17);
        }

        if (els.cashAsOf) {
            const asOfFormatted = cash.as_of_date
                ? `${tvLabel('cash_as_of_prefix')} ${formatIsoDateForLocale(cash.as_of_date, activeLocaleTag())}`
                : (cash.period_label || '');
            els.cashAsOf.textContent = asOfFormatted;
        }

        if (els.cashIncome) {
            els.cashIncome.textContent = String(cash.income_formatted || '+0');
        }
        if (els.cashExpense) {
            els.cashExpense.textContent = String(cash.expense_formatted || '−0');
        }
    }

    function renderWeatherWidget() {
        if (!els.weatherWidget) return;
        const weather = snapshot.weather || {};
        const isEn = (snapshot.display_settings?.display_language || 'id') === 'en';
        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';

        if (weather.available && weather.temperature_c !== null && weather.temperature_c !== undefined) {
            if (els.weatherTemp) {
                els.weatherTemp.textContent = `${weather.temperature_c}°C`;
                els.weatherTemp.classList.remove('tv-weather-temp-fallback');
            }
            if (els.weatherCondition) {
                els.weatherCondition.textContent = isEn
                    ? (weather.condition_en || weather.condition_id || '')
                    : (weather.condition_id || weather.condition_en || '');
            }
            if (els.weatherHumidity) {
                els.weatherHumidity.textContent = weather.humidity !== null && weather.humidity !== undefined
                    ? `${tvLabel('weather_humidity')} ${weather.humidity}%`
                    : '';
            }
            return;
        }

        // Clean fallback when weather is disabled or offline before first sync
        if (els.weatherTemp) {
            els.weatherTemp.textContent = resolveTimezoneAbbr(tz);
            els.weatherTemp.classList.add('tv-weather-temp-fallback');
        }
        if (els.weatherCondition) {
            els.weatherCondition.textContent = snapshot.mosque?.location_label || snapshot.mosque?.short_address || '';
        }
        if (els.weatherHumidity) {
            els.weatherHumidity.textContent = snapshot.mosque?.contact || '';
        }
    }

    function getActiveQuotes() {
        const settings = snapshot.display_settings || {};
        if (Array.isArray(settings.left_quotes) && settings.left_quotes.length > 0) {
            const cleaned = settings.left_quotes
                .filter((q) => q && typeof q.text === 'string' && q.text.trim() !== '')
                .map((q) => ({
                    text: q.text.trim(),
                    source: String(q.source || '').trim(),
                }));
            if (cleaned.length > 0) {
                return cleaned;
            }
        }

        const singleText = String(settings.left_quote_text || '').trim();
        const singleSource = String(settings.left_quote_source || '').trim();
        if (singleText !== '') {
            return [{ text: singleText, source: singleSource }];
        }

        return DEFAULT_QUOTES_ID;
    }

    function renderQuoteDots(total, activeIdx) {
        if (!els.quoteDots) return;
        if (total <= 1) {
            els.quoteDots.innerHTML = '';
            return;
        }
        const maxDots = Math.min(total, 6);
        const start = total > maxDots
            ? Math.max(0, Math.min(total - maxDots, activeIdx - Math.floor(maxDots / 2)))
            : 0;
        const html = [];
        for (let i = start; i < start + maxDots; i += 1) {
            html.push(`<span class="tv-quote-dot ${i === activeIdx ? 'is-active' : ''}"></span>`);
        }
        els.quoteDots.innerHTML = html.join('');
    }

    function renderCurrentQuote(animate = false) {
        const quotes = getActiveQuotes();
        if (quotes.length === 0) return;

        if (currentQuoteIdx >= quotes.length) {
            currentQuoteIdx = 0;
        }

        const active = quotes[currentQuoteIdx];
        const applyQuoteContent = () => {
            if (els.quoteText) {
                const clean = active.text.replace(/^[“"]|[”"]$/g, '');
                els.quoteText.textContent = `“${clean}”`;
            }
            if (els.quoteSource) {
                els.quoteSource.textContent = active.source;
                els.quoteSource.classList.toggle('hidden', active.source === '');
            }
            renderQuoteDots(quotes.length, currentQuoteIdx);
        };

        if (!animate || !els.quoteStage) {
            applyQuoteContent();
            return;
        }

        if (quoteTransitionTimer) {
            window.clearTimeout(quoteTransitionTimer);
        }

        els.quoteStage.classList.remove('tv-quote-entering');
        els.quoteStage.classList.add('tv-quote-leaving');

        quoteTransitionTimer = window.setTimeout(() => {
            applyQuoteContent();
            els.quoteStage.classList.remove('tv-quote-leaving');
            void els.quoteStage.offsetWidth;
            els.quoteStage.classList.add('tv-quote-entering');
        }, 220);
    }

    function scheduleNextQuote() {
        if (quoteTimer) {
            window.clearTimeout(quoteTimer);
        }
        const rotationSec = Math.max(8, Math.min(60, Number(snapshot.display_settings?.quote_rotation_seconds || 15)));
        quoteTimer = window.setTimeout(() => {
            const quotes = getActiveQuotes();
            if (lastMode === 'NORMAL' && quotes.length > 1) {
                currentQuoteIdx = (currentQuoteIdx + 1) % quotes.length;
                renderCurrentQuote(true);
            }
            scheduleNextQuote();
        }, rotationSec * 1000);
    }

    function renderQuoteAndAdab() {
        const settings = snapshot.display_settings || {};
        const quotes = getActiveQuotes();
        const sig = JSON.stringify(quotes);
        if (sig !== lastQuotesSignature) {
            lastQuotesSignature = sig;
            if (currentQuoteIdx >= quotes.length) {
                currentQuoteIdx = 0;
            }
            renderCurrentQuote(false);
            scheduleNextQuote();
        }

        if (els.adabList) {
            const items = Array.isArray(settings.adab_items) && settings.adab_items.length > 0
                ? settings.adab_items.slice(0, 4)
                : DEFAULT_ADAB_ITEMS_ID;
            els.adabList.innerHTML = items
                .map((item, idx) => `
                    <div class="tv-adab-item flex flex-col items-center justify-center text-center">
                        <span class="tv-adab-icon inline-flex items-center justify-center shrink-0" aria-hidden="true">${resolveAdabIconSvg(item, idx)}</span>
                        <span class="tv-adab-label font-semibold">${formatAdabTwoLines(item)}</span>
                    </div>
                `)
                .join('');
        }
    }

    function applyMosqueHeader() {
        applyThemeAndTimeMode();
        const m = snapshot.mosque || {};
        const mosqueName = String(m.name || 'Masjid').trim();

        if (els.mosqueName) {
            els.mosqueName.textContent = mosqueName;
            els.mosqueName.classList.toggle('tv-mosque-name-compact', mosqueName.length > 18 && mosqueName.length <= 30);
            els.mosqueName.classList.toggle('tv-mosque-name-xs', mosqueName.length > 30);
        }

        if (els.mosqueContact) {
            if (m.contact) {
                els.mosqueContact.textContent = m.contact;
                els.mosqueContact.classList.remove('hidden');
            } else {
                els.mosqueContact.classList.add('hidden');
            }
        }

        if (els.logoWrap && els.logoImg) {
            if (m.logo_url) {
                els.logoImg.src = m.logo_url;
                els.logoImg.onerror = () => {
                    els.logoImg.classList.add('hidden');
                    els.logoWrap.classList.remove('tv-logo-has-img');
                };
                els.logoImg.classList.remove('hidden');
                els.logoWrap.classList.add('tv-logo-has-img');
            } else {
                els.logoImg.classList.add('hidden');
                els.logoWrap.classList.remove('tv-logo-has-img');
            }
        }

        syncArchCarousel();

        if (els.prayerScheduleTitle) {
            els.prayerScheduleTitle.textContent = tvLabel('prayer_schedule_title');
        }
        if (els.prayerLocation) {
            els.prayerLocation.textContent = m.location_label || m.short_address || '';
        }
        if (els.infoHeaderTitle) {
            els.infoHeaderTitle.textContent = tvLabel('info_panel_title');
        }
        if (els.tickerBadge) {
            els.tickerBadge.textContent = tvLabel('ticker_badge');
        }

        // Keep prayer row names synced with active display language
        for (const pKey of PRAYER_DISPLAY_ORDER) {
            const row = document.querySelector(`[data-prayer-row="${pKey}"]`);
            const nameEl = row?.querySelector('.tv-prayer-row-name');
            if (nameEl) {
                nameEl.textContent = prayerNameLabel(pKey);
            }
        }

        const hasTickerItems = Array.isArray(snapshot.running_text) && snapshot.running_text.length > 0;
        const showTicker = snapshot.display_settings?.show_ticker !== false && hasTickerItems;
        if (els.footer) {
            els.footer.classList.toggle('hidden', !showTicker);
            els.footer.classList.toggle('flex', showTicker);
            const fontScale = snapshot.display_settings?.ticker_font_scale || 'normal';
            els.footer.classList.remove('tv-footer-sm', 'tv-footer-normal', 'tv-footer-lg');
            els.footer.classList.add(`tv-footer-${fontScale === 'sm' || fontScale === 'lg' ? fontScale : 'normal'}`);
        }

        renderCashWidget();
        renderQuoteAndAdab();
        renderWeatherWidget();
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

        let activeRowIndex = -1;

        PRAYER_DISPLAY_ORDER.forEach((key, idx) => {
            const row = document.querySelector(`[data-prayer-row="${key}"]`);
            const timeEl = document.querySelector(`[data-prayer-time="${key}"]`);
            const badgeEl = document.querySelector(`[data-prayer-badge="${key}"]`);
            const statusEl = document.querySelector(`[data-prayer-status="${key}"]`);
            const iqamahEl = document.querySelector(`[data-prayer-iqamah="${key}"]`);
            if (!row || !timeEl) return;

            timeEl.textContent = verified && times[key] ? times[key] : '--:--';
            row.classList.remove('tv-prayer-row-before-active');

            if (key === 'syuruq') {
                const dhuhaTimeEl = document.querySelector('[data-prayer-time="dhuha"]');
                if (dhuhaTimeEl) {
                    dhuhaTimeEl.textContent = verified && times.dhuha ? times.dhuha : '--:--';
                }
            }

            if (!obligatoryKeys.has(key)) {
                const refMin = verified ? parseTimeMinutes(times[key], null) : null;
                const refPassed = refMin !== null && refMin <= nowLocalMin;
                row.classList.toggle('tv-prayer-row-passed', refPassed);
                row.classList.remove('tv-prayer-row-current', 'tv-prayer-row-next');
                return;
            }

            const isCurrent = resolvedState.activePrayer === key && resolvedState.mode !== 'NORMAL';
            const isNext = !isCurrent && resolvedState.nextPrayer === key;
            const prayerAtMs = utcObligatory[key] ? Date.parse(utcObligatory[key]) : NaN;
            const isPassed = verified && !isCurrent && !isNext && !Number.isNaN(prayerAtMs) && prayerAtMs <= nowMs;

            row.classList.toggle('tv-prayer-row-current', isCurrent);
            row.classList.toggle('tv-prayer-row-next', isNext);
            row.classList.toggle('tv-prayer-row-passed', isPassed);

            if (isCurrent || isNext) {
                activeRowIndex = idx;
            }

            if (statusEl) {
                statusEl.textContent = isCurrent
                    ? tvLabel('current_badge')
                    : (isNext ? tvLabel('towards') : '');
            }

            if (iqamahEl) {
                if (key === 'isya') {
                    iqamahEl.textContent = '';
                    iqamahEl.classList.add('hidden');
                } else {
                    const iqamahMin = Number(iqamahRules[key] ?? 0);
                    const iqamahTime = verified && times[key] && iqamahMin > 0
                        ? addMinutesToTimeString(times[key], iqamahMin)
                        : null;
                    iqamahEl.textContent = iqamahTime ? `${tvLabel('iqamah_label')} ${iqamahTime}` : '';
                    const shouldShowIqamah = Boolean(iqamahTime) && (isCurrent || isNext);
                    iqamahEl.classList.toggle('hidden', !shouldShowIqamah);
                }
            }

            if (badgeEl) {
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
        });

        // Hide the horizontal divider directly above the active blue gradient pill so it floats cleanly
        if (activeRowIndex > 0) {
            const prevKey = PRAYER_DISPLAY_ORDER[activeRowIndex - 1];
            const prevRow = document.querySelector(`[data-prayer-row="${prevKey}"]`);
            if (prevRow) {
                prevRow.classList.add('tv-prayer-row-before-active');
            }
        }

        // Update Countdown Box (Card 2B)
        if (!verified) {
            if (els.nextPrayerLabel) els.nextPrayerLabel.textContent = '';
            if (els.nextPrayerName) els.nextPrayerName.textContent = tvLabel('schedule_unavailable');
            if (els.nextPrayerCountdown) els.nextPrayerCountdown.textContent = '--:--:--';
            els.countdownCard?.classList.remove('tv-countdown-urgent');
            return;
        }

        if (resolvedState.mode !== 'NORMAL' && resolvedState.activePrayer && resolvedState.remainingSeconds > 0) {
            const pName = prayerNameLabel(resolvedState.activePrayer);
            const prefix = resolvedState.mode === 'IQAMAH'
                ? tvLabel('iqamah_label')
                : tvLabel('countdown_prefix');
            if (els.nextPrayerLabel) els.nextPrayerLabel.textContent = prefix;
            if (els.nextPrayerName) els.nextPrayerName.textContent = pName;
            if (els.nextPrayerCountdown) {
                els.nextPrayerCountdown.textContent = formatCountdown(resolvedState.remainingSeconds, true);
            }
            els.countdownCard?.classList.toggle('tv-countdown-urgent', resolvedState.remainingSeconds < 600);
        } else if (resolvedState.nextPrayer && resolvedState.nextPrayerAtMs) {
            const diffSec = Math.max(0, Math.ceil((resolvedState.nextPrayerAtMs - nowMs) / 1000));
            if (els.nextPrayerLabel) els.nextPrayerLabel.textContent = tvLabel('countdown_prefix');
            if (els.nextPrayerName) els.nextPrayerName.textContent = prayerNameLabel(resolvedState.nextPrayer);
            if (els.nextPrayerCountdown) {
                els.nextPrayerCountdown.textContent = formatCountdown(diffSec, true);
            }
            els.countdownCard?.classList.toggle('tv-countdown-urgent', diffSec > 0 && diffSec < 600);
        } else {
            if (els.nextPrayerLabel) els.nextPrayerLabel.textContent = '';
            if (els.nextPrayerName) els.nextPrayerName.textContent = tvLabel('finished_today');
            if (els.nextPrayerCountdown) els.nextPrayerCountdown.textContent = '--:--:--';
            els.countdownCard?.classList.remove('tv-countdown-urgent');
        }
    }

    function renderSlideDots(slides, activeIndex, durationSec = 25) {
        if (!els.slideDots) return;
        const total = slides.length;
        const safeSec = Math.max(15, Math.min(90, Number(durationSec) || 25));
        if (total <= 1) {
            els.slideDots.innerHTML = total === 1
                ? `<span class="tv-slide-dot is-active" style="--slide-duration: ${safeSec}s"></span>`
                : '';
            return;
        }

        const maxVisible = 7;
        let start = 0;
        let end = total;
        if (total > maxVisible) {
            start = Math.max(0, Math.min(total - maxVisible, activeIndex - Math.floor(maxVisible / 2)));
            end = start + maxVisible;
        }

        const html = [];
        for (let i = start; i < end; i += 1) {
            const activeStyle = i === activeIndex ? ` style="--slide-duration: ${safeSec}s"` : '';
            html.push(`<span class="tv-slide-dot ${i === activeIndex ? 'is-active' : ''}"${activeStyle}></span>`);
        }
        els.slideDots.innerHTML = html.join('');
    }

    function renderFallbackArchHero() {
        const m = snapshot.mosque || {};
        return `
            <div class="tv-arch-hero">
                <div class="tv-arch-hero-frame" aria-hidden="true"></div>
                <div class="tv-arch-hero-kicker">${escapeHtml(tvLabel('mosque_identity'))}</div>
                <div class="tv-arch-hero-title">${escapeHtml(m.name || 'Masjid')}</div>
                ${m.short_address ? `<div class="tv-arch-hero-sub">${escapeHtml(m.short_address)}</div>` : ''}
                ${m.contact ? `<div class="tv-arch-hero-pill">${escapeHtml(m.contact)}</div>` : ''}
            </div>
        `;
    }

    function renderSlideHtml(slide) {
        const d = slide.data || {};
        const localeTag = activeLocaleTag();

        // MODE POSTER (3:4 Portrait Poster / Video)
        if (slide.type === 'gallery' && d.media_url) {
            const fitClass = d.crop_mode === 'cover' ? 'object-cover' : 'object-contain';
            return `
                <div class="tv-poster-stage">
                    <div class="tv-poster-frame-3x4">
                        ${d.kind === 'video'
                            ? `<video src="${escapeHtml(d.media_url)}" autoplay muted playsinline loop class="tv-poster-media ${fitClass}"></video>`
                            : `<img src="${escapeHtml(d.media_url)}" alt="${escapeHtml(slide.title)}" class="tv-poster-media ${fitClass}">`}
                    </div>
                </div>
            `;
        }

        // SLIDE: Jadwal Petugas Sholat Jumat (Portrait Stack)
        if (slide.type === 'friday_schedule') {
            const muadzinName = String(d.muadzin_name || '').trim();
            const upcomingRows = (d.upcoming || [])
                .filter((u) => u.friday_date && u.friday_date !== d.friday_date)
                .slice(0, 3);

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        <span class="tv-info-pill">${escapeHtml(formatDayDateForLocale(d.friday_date, localeTag))}</span>
                    </div>

                    <div class="tv-info-hero-box">
                        <div class="tv-info-kicker">${escapeHtml(tvLabel('friday_khatib'))}</div>
                        <div class="tv-info-hero-name">${escapeHtml(d.khatib_name)}</div>
                        ${muadzinName ? `
                            <div class="tv-info-meta-grid" style="grid-template-columns: minmax(0, 1fr);">
                                <div>
                                    <div class="tv-info-meta-label">${escapeHtml(tvLabel('friday_muadzin'))}</div>
                                    <div class="tv-info-meta-val">${escapeHtml(muadzinName)}</div>
                                </div>
                            </div>
                        ` : ''}
                        ${d.notes ? `<div class="tv-info-hero-sub">${escapeHtml(d.notes)}</div>` : ''}
                    </div>

                    ${upcomingRows.length > 0 ? `
                        <div class="tv-info-list">
                            <div class="tv-info-section-label">${escapeHtml(tvLabel('friday_upcoming'))}</div>
                            ${upcomingRows.map((u) => {
                                const upcomingMuadzin = String(u.muadzin_name || '').trim();
                                return `
                                    <div class="tv-info-list-item">
                                        <div class="tv-info-item-top">
                                            <span class="tv-info-item-date">${escapeHtml(formatIsoDateForLocale(u.friday_date, localeTag))}</span>
                                        </div>
                                        <div class="tv-info-item-title">${escapeHtml(u.khatib_name)}</div>
                                        ${upcomingMuadzin ? `<div class="tv-info-item-desc">${escapeHtml(tvLabel('friday_muadzin'))}: ${escapeHtml(upcomingMuadzin)}</div>` : ''}
                                    </div>
                                `;
                            }).join('')}
                        </div>
                    ` : ''}
                </div>
            `;
        }

        // SLIDE: Rekap Saldo (Portrait Stacked Tiles)
        if (slide.type === 'finance_balance') {
            const primary = d.primary || null;
            if (!primary) return renderFallbackArchHero();
            const periodLabel = primary.period_label || `${tvLabel('annual_year_prefix')} ${primary.year}`;
            const badgeText = primary.is_current_month
                ? `${tvLabel('current_month_badge')} · ${periodLabel}`
                : periodLabel;

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        <span class="tv-info-pill">${escapeHtml(badgeText)}</span>
                    </div>

                    <div class="tv-fin-stack">
                        <div class="tv-fin-balance-tile tv-fin-balance-tile-closing">
                            <div class="tv-fin-balance-lbl">${escapeHtml(tvLabel('closing_balance'))}</div>
                            <div class="tv-fin-balance-val" data-countup-idr="${escapeHtml(primary.closing_balance || '0')}">${escapeHtml(primary.formatted_closing_balance || 'Rp 0')}</div>
                        </div>
                        <div class="tv-fin-balance-tile">
                            <div class="tv-fin-balance-lbl">${escapeHtml(tvLabel('total_income_label'))} · ${escapeHtml(periodLabel)}</div>
                            <div class="tv-fin-balance-val tv-fin-balance-val-income" data-countup-idr="${escapeHtml(primary.total_income || '0')}">${escapeHtml(primary.formatted_income || 'Rp 0')}</div>
                        </div>
                        <div class="tv-fin-balance-tile">
                            <div class="tv-fin-balance-lbl">${escapeHtml(tvLabel('total_expense_label'))} · ${escapeHtml(periodLabel)}</div>
                            <div class="tv-fin-balance-val tv-fin-balance-val-expense" data-countup-idr="${escapeHtml(primary.total_expense || '0')}">${escapeHtml(primary.formatted_expense || 'Rp 0')}</div>
                        </div>
                    </div>

                    ${primary.notes ? `<p class="tv-fin-balance-note">${escapeHtml(primary.notes)}</p>` : ''}
                </div>
            `;
        }

        // SLIDE: Laporan Keuangan (5 Pemasukan & 5 Pengeluaran Terbaru — Stacked Vertically for 624px width)
        if (slide.type === 'finance_summary') {
            const incomeRows = (d.income_entries || []).slice(0, 5);
            const expenseRows = (d.expense_entries || []).slice(0, 5);

            const renderGroup = (title, rows, toneClass) => `
                <div class="tv-fin-ledger-group">
                    <div class="tv-fin-ledger-head ${toneClass}">
                        <span>${escapeHtml(title)}</span>
                        <span class="tv-fin-ledger-head-sub">${escapeHtml(tvLabel('latest_5_note'))}</span>
                    </div>
                    <div class="tv-fin-ledger-rows">
                        ${rows.length > 0
                            ? rows.map((r) => `
                                <div class="tv-fin-ledger-row">
                                    <span class="tv-fin-ledger-date">${escapeHtml(formatShortDateForLocale(r.date, localeTag))}</span>
                                    <span class="tv-fin-ledger-desc">${escapeHtml(r.description)}</span>
                                    <span class="tv-fin-ledger-amt ${toneClass}">${escapeHtml(r.formatted_amount)}</span>
                                </div>
                            `).join('')
                            : `<div class="tv-fin-ledger-row"><span class="tv-fin-ledger-desc">${escapeHtml(tvLabel('no_entries'))}</span></div>`
                        }
                    </div>
                </div>
            `;

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        ${d.period_label ? `<span class="tv-info-pill-soft">${escapeHtml(d.period_label)}</span>` : ''}
                    </div>
                    <div class="tv-fin-stack">
                        ${renderGroup(tvLabel('income'), incomeRows, 'tv-tone-income')}
                        ${renderGroup(tvLabel('expense'), expenseRows, 'tv-tone-expense')}
                    </div>
                </div>
            `;
        }

        // SLIDE: Kultum Malam Ahad & Kultum Jumat Pagi (Matches Mode informasi@2x.png clean vertical list!)
        if (slide.type === 'kultum_malam_ahad' || slide.type === 'kultum_jumat_pagi') {
            const items = (d.schedules || []).slice(0, 5);

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        ${d.time_label ? `<span class="tv-info-pill">${escapeHtml(d.time_label)}</span>` : ''}
                    </div>

                    <div class="tv-info-list">
                        ${items.map((item, idx) => `
                            <div class="tv-info-list-item ${idx === 0 ? 'tv-info-list-item-highlight' : ''}">
                                <div class="tv-info-item-top">
                                    <span class="tv-info-item-date">${escapeHtml(formatDayDateForLocale(item.date, localeTag))}</span>
                                </div>
                                <div class="tv-info-item-title ${idx === 0 ? 'tv-info-item-title-lg' : ''}">${escapeHtml(item.speaker_name)}</div>
                                ${item.topic ? `<div class="tv-info-item-desc">${escapeHtml(item.topic)}</div>` : ''}
                            </div>
                        `).join('')}
                    </div>
                </div>
            `;
        }

        // SLIDE: PHBI Countdown (Arch-Framed Hero Card matching Mode poster@2x.png)
        if (slide.type === 'phbi_countdown') {
            const countdownDisplay = d.is_today
                ? tvLabel('today')
                : `${d.days_remaining} ${tvLabel('days_remaining')}`;

            return `
                <div class="tv-arch-hero">
                    <div class="tv-arch-hero-frame" aria-hidden="true"></div>
                    <div class="tv-arch-hero-kicker">${escapeHtml(tvLabel('phbi_label'))}</div>
                    <div class="tv-arch-hero-title">${escapeHtml(slide.title)}</div>
                    <div class="tv-arch-hero-big-num">${escapeHtml(countdownDisplay)}</div>
                    <div class="tv-arch-hero-pill">${escapeHtml(formatIsoDateForLocale(d.event_date, localeTag))}</div>
                    ${d.hijri_reference ? `<div class="tv-arch-hero-sub">${escapeHtml(d.hijri_reference)}</div>` : ''}
                    <div class="tv-arch-hero-footer">${escapeHtml(snapshot.mosque?.name || '')}</div>
                </div>
            `;
        }

        // SLIDE: Ramadhan Tarawih
        if (slide.type === 'ramadan_tarawih') {
            const nowMs = clock.nowMs();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const entries = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = entries[0];
            if (!active) return '';
            const upcoming = entries.slice(1, 4);
            const isTonight = active.date === todayIso;
            const badgeText = isTonight ? tvLabel('tarawih_tonight') : tvLabel('tarawih_next');

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        <span class="tv-info-pill">${escapeHtml(tvLabel('ramadan_night_prefix'))}${escapeHtml(active.ramadan_day)} / ${escapeHtml(d.duration_days || 30)}</span>
                    </div>

                    <div class="tv-info-hero-box">
                        <div class="tv-info-item-top">
                            <span class="tv-info-pill">${escapeHtml(badgeText)}</span>
                            <span class="tv-info-item-date">${escapeHtml(active.time_label || "Ba'da Isya")}</span>
                        </div>
                        <div class="tv-info-kicker">${escapeHtml(tvLabel('tarawih_speaker'))}</div>
                        <div class="tv-info-hero-name">${escapeHtml(active.speaker_name)}</div>
                        ${active.topic ? `<div class="tv-info-hero-sub">${escapeHtml(active.topic)}</div>` : ''}
                        <div class="tv-info-item-date">${escapeHtml(formatDayDateForLocale(active.date, localeTag))}</div>
                    </div>

                    ${upcoming.length > 0 ? `
                        <div class="tv-info-list">
                            <div class="tv-info-section-label">${escapeHtml(tvLabel('tarawih_upcoming'))}</div>
                            ${upcoming.map((item) => `
                                <div class="tv-info-list-item">
                                    <div class="tv-info-item-top">
                                        <span class="tv-info-item-date">${escapeHtml(tvLabel('ramadan_night_prefix'))}${escapeHtml(item.ramadan_day)}</span>
                                        <span class="tv-info-item-date">${escapeHtml(formatShortDateForLocale(item.date, localeTag))}</span>
                                    </div>
                                    <div class="tv-info-item-title">${escapeHtml(item.speaker_name)}</div>
                                </div>
                            `).join('')}
                        </div>
                    ` : ''}
                </div>
            `;
        }

        // SLIDE: Ramadhan Kuliah Subuh
        if (slide.type === 'ramadan_kuliah_subuh') {
            const nowMs = clock.nowMs();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const entries = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = entries[0];
            if (!active) return '';
            const upcoming = entries.slice(1, 4);
            const isToday = active.date === todayIso;
            const badgeText = isToday ? tvLabel('kuliah_subuh_today') : tvLabel('kuliah_subuh_next');

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        <span class="tv-info-pill">${escapeHtml(active.ramadan_day)} ${escapeHtml(tvLabel('ramadan_day_suffix'))}</span>
                    </div>

                    <div class="tv-info-hero-box">
                        <div class="tv-info-item-top">
                            <span class="tv-info-pill">${escapeHtml(badgeText)}</span>
                            <span class="tv-info-item-date">${escapeHtml(formatDayDateForLocale(active.date, localeTag))}</span>
                        </div>
                        <div class="tv-info-kicker">${escapeHtml(tvLabel('kuliah_subuh_speaker'))}</div>
                        <div class="tv-info-hero-name">${escapeHtml(active.speaker_name)}</div>
                        ${active.topic ? `<div class="tv-info-hero-sub">${escapeHtml(active.topic)}</div>` : ''}
                        <div class="tv-info-meta-grid" style="grid-template-columns: minmax(0, 1fr);">
                            <div>
                                <div class="tv-info-meta-label">${escapeHtml(tvLabel('kuliah_subuh_mc'))}</div>
                                <div class="tv-info-meta-val">${escapeHtml(active.mc_name || '-')}</div>
                            </div>
                        </div>
                    </div>

                    ${upcoming.length > 0 ? `
                        <div class="tv-info-list">
                            <div class="tv-info-section-label">${escapeHtml(tvLabel('kuliah_subuh_upcoming'))}</div>
                            ${upcoming.map((item) => `
                                <div class="tv-info-list-item">
                                    <div class="tv-info-item-top">
                                        <span class="tv-info-item-date">${escapeHtml(item.ramadan_day)} ${escapeHtml(tvLabel('ramadan_day_suffix'))}</span>
                                        <span class="tv-info-item-date">${escapeHtml(formatShortDateForLocale(item.date, localeTag))}</span>
                                    </div>
                                    <div class="tv-info-item-title">${escapeHtml(item.speaker_name)}</div>
                                    ${item.mc_name ? `<div class="tv-info-item-desc">MC: ${escapeHtml(item.mc_name)}</div>` : ''}
                                </div>
                            `).join('')}
                        </div>
                    ` : ''}
                </div>
            `;
        }

        // SLIDE: Ramadhan Buka Bersama Jumat
        if (slide.type === 'ramadan_buka_bersama') {
            const nowMs = clock.nowMs();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const entries = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = entries[0];
            if (!active) return '';
            const upcoming = entries.slice(1, 4);
            const isToday = active.date === todayIso;
            const badgeText = isToday ? tvLabel('buka_bersama_today') : tvLabel('buka_bersama_next');

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        <span class="tv-info-pill">${escapeHtml(tvLabel('friday_index_prefix'))}${escapeHtml(active.friday_index)}</span>
                    </div>

                    <div class="tv-info-hero-box">
                        <div class="tv-info-item-top">
                            <span class="tv-info-pill">${escapeHtml(badgeText)}</span>
                            <span class="tv-info-item-date">${escapeHtml(formatDayDateForLocale(active.date, localeTag))}</span>
                        </div>
                        <div class="tv-info-kicker">${escapeHtml(tvLabel('buka_bersama_speaker'))}</div>
                        <div class="tv-info-hero-name">${escapeHtml(active.speaker_name || active.title)}</div>
                        ${active.speaker_name && active.title ? `<div class="tv-info-hero-sub">${escapeHtml(active.title)}</div>` : ''}
                        <div class="tv-info-meta-grid">
                            <div>
                                <div class="tv-info-meta-label">${escapeHtml(tvLabel('buka_bersama_mc'))}</div>
                                <div class="tv-info-meta-val">${escapeHtml(active.mc_name || '-')}</div>
                            </div>
                            <div>
                                <div class="tv-info-meta-label">${escapeHtml(active.start_time || '16:30')} WIB</div>
                                <div class="tv-info-meta-val">${escapeHtml(active.venue || '-')}</div>
                            </div>
                        </div>
                    </div>

                    ${upcoming.length > 0 ? `
                        <div class="tv-info-list">
                            <div class="tv-info-section-label">${escapeHtml(tvLabel('buka_bersama_upcoming'))}</div>
                            ${upcoming.map((item) => `
                                <div class="tv-info-list-item">
                                    <div class="tv-info-item-top">
                                        <span class="tv-info-item-date">${escapeHtml(tvLabel('friday_index_prefix'))}${escapeHtml(item.friday_index)}</span>
                                        <span class="tv-info-item-date">${escapeHtml(formatShortDateForLocale(item.date, localeTag))}</span>
                                    </div>
                                    <div class="tv-info-item-title">${escapeHtml(item.speaker_name || item.title)}</div>
                                    ${item.mc_name ? `<div class="tv-info-item-desc">MC: ${escapeHtml(item.mc_name)}</div>` : ''}
                                </div>
                            `).join('')}
                        </div>
                    ` : ''}
                </div>
            `;
        }

        // SLIDE: Booking Serambi Masjid
        if (slide.type === 'serambi_booking') {
            const nowMs = clock.nowMs();
            const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
            const todayIso = getLocalIsoDate(nowMs, tz);
            const bookings = filterActiveTimeboundItems(slide, nowMs) || [];
            const active = bookings[0];
            if (!active) return '';
            const upcoming = bookings.slice(1, 4);

            const startMs = active.starts_at_utc ? Date.parse(active.starts_at_utc) : NaN;
            const isOngoing = !Number.isNaN(startMs) && nowMs >= startMs;
            const isToday = active.booking_date === todayIso;
            const statusText = isOngoing
                ? tvLabel('serambi_ongoing')
                : (isToday ? tvLabel('serambi_today') : tvLabel('serambi_scheduled'));

            return `
                <div class="tv-info-shell">
                    <div class="tv-info-head">
                        <h3 class="tv-info-slide-title">${escapeHtml(slide.title)}</h3>
                        <span class="tv-info-pill-soft">${escapeHtml(bookings.length)} ${escapeHtml(tvLabel('serambi_booked_badge'))}</span>
                    </div>

                    <div class="tv-info-hero-box">
                        <div class="tv-info-item-top">
                            <span class="tv-info-pill">${escapeHtml(statusText)}</span>
                            <span class="tv-info-item-date">${escapeHtml(active.area_name)}</span>
                        </div>
                        <div class="tv-info-hero-name">${escapeHtml(active.event_name)}</div>
                        <div class="tv-info-hero-sub">${escapeHtml(formatDayDateForLocale(active.booking_date, localeTag))} · ${escapeHtml(active.start_time)}–${escapeHtml(active.end_time)} WIB</div>
                        <div class="tv-info-meta-grid">
                            <div>
                                <div class="tv-info-meta-label">${escapeHtml(tvLabel('serambi_organizer'))}</div>
                                <div class="tv-info-meta-val">${escapeHtml(active.organizer_name)}</div>
                            </div>
                            <div>
                                <div class="tv-info-meta-label">${escapeHtml(tvLabel('serambi_contact'))}</div>
                                <div class="tv-info-meta-val">${escapeHtml(active.contact_phone)}</div>
                            </div>
                        </div>
                    </div>

                    ${upcoming.length > 0 ? `
                        <div class="tv-info-list">
                            <div class="tv-info-section-label">${escapeHtml(tvLabel('serambi_upcoming'))}</div>
                            ${upcoming.map((b) => `
                                <div class="tv-info-list-item">
                                    <div class="tv-info-item-top">
                                        <span class="tv-info-item-date">${escapeHtml(formatShortDateForLocale(b.booking_date, localeTag))} · ${escapeHtml(b.start_time)}–${escapeHtml(b.end_time)}</span>
                                        <span class="tv-info-item-date">${escapeHtml(b.area_name)}</span>
                                    </div>
                                    <div class="tv-info-item-title">${escapeHtml(b.event_name)}</div>
                                    <div class="tv-info-item-desc">${escapeHtml(b.organizer_name)} · WA: ${escapeHtml(b.contact_phone)}</div>
                                </div>
                            `).join('')}
                        </div>
                    ` : ''}
                </div>
            `;
        }

        return renderFallbackArchHero();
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
            theme: root.dataset.theme || 'sky',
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

        if (els.debugPrev) els.debugPrev.addEventListener('click', goPrevSlide);
        if (els.debugNext) els.debugNext.addEventListener('click', goNextSlide);
        if (els.debugPause) els.debugPause.addEventListener('click', toggleAutoPlay);
        if (els.debugAudioTest) {
            els.debugAudioTest.addEventListener('click', async () => {
                if (adhanBeepInterval !== null) {
                    stopAdhanBeepAlert();
                } else {
                    await startAdhanBeepAlert(ADHAN_BEEP_DURATION_SECONDS, { manual: true });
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
            const total = 15;
            const cycleIndex = Math.floor(elapsedSec / total);
            return {
                ...resolved,
                mode: 'PRE_ADHAN',
                activePrayer: targetPrayer,
                stateEventKey: `debug:${targetPrayer}:PRE_ADHAN_10S:${Math.round(previewSimStartMs)}:${cycleIndex}`,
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

    const INFO_TRANSITION_VARIANTS = ['tv-fx-glide-left', 'tv-fx-curtain-rise', 'tv-fx-soft-flip', 'tv-fx-split-veil'];
    const POSTER_TRANSITION_VARIANTS = ['tv-fx-depth-zoom', 'tv-fx-iris-expand', 'tv-fx-glide-left'];

    function pickSlideTransitionClass(slide) {
        slideTransitionCount += 1;
        const isPosterOrArch = slide && (slide.type === 'gallery' || slide.type === 'phbi_countdown');
        const pool = isPosterOrArch ? POSTER_TRANSITION_VARIANTS : INFO_TRANSITION_VARIANTS;
        return pool[slideTransitionCount % pool.length];
    }

    function animateBalanceCounters(container) {
        if (!container || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }
        const nodes = container.querySelectorAll('[data-countup-idr]');
        if (!nodes.length) return;

        const formatIdrWhole = (num) => {
            const neg = num < 0;
            const rounded = Math.round(Math.abs(num));
            return `${neg ? '-Rp ' : 'Rp '}${rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
        };

        nodes.forEach((node, idx) => {
            const target = Number(node.dataset.countupIdr);
            const finalText = node.textContent || 'Rp 0';
            if (!Number.isFinite(target) || target === 0) return;

            const startVal = target * 0.55;
            const durationMs = 680;
            const delayMs = 150 + idx * 90;
            const startTime = performance.now() + delayMs;

            const step = (now) => {
                if (!node.isConnected) return;
                if (now < startTime) {
                    window.requestAnimationFrame(step);
                    return;
                }
                const t = Math.min(1, (now - startTime) / durationMs);
                const eased = 1 - ((1 - t) ** 3);
                if (t >= 1) {
                    node.textContent = finalText;
                    return;
                }
                node.textContent = formatIdrWhole(startVal + (target - startVal) * eased);
                window.requestAnimationFrame(step);
            };

            window.requestAnimationFrame(step);
        });
    }

    function mountSlideLayer(htmlContent, fxClass, animateOverlap) {
        if (slideTransitionTimer) {
            window.clearTimeout(slideTransitionTimer);
            slideTransitionTimer = null;
        }

        // Remove any previously exiting layers immediately if rapid switching occurs
        els.slideContent.querySelectorAll('.tv-slide-layer-leaving').forEach((el) => el.remove());

        const existingLayer = els.slideContent.querySelector('.tv-slide-layer');
        const nextLayer = document.createElement('div');
        nextLayer.className = `tv-slide-layer ${fxClass} tv-slide-layer-entering`;
        nextLayer.innerHTML = htmlContent;

        nextLayer.querySelectorAll('img').forEach((img) => {
            img.addEventListener('error', () => {
                img.style.display = 'none';
                if (!isPreviewMode) {
                    client.sendAck('asset_failed', snapshot.snapshot_version, null, img.src.slice(0, 180));
                }
            });
        });

        if (existingLayer && animateOverlap) {
            existingLayer.classList.remove(
                'tv-slide-layer-entering',
                ...INFO_TRANSITION_VARIANTS,
                ...POSTER_TRANSITION_VARIANTS,
            );
            existingLayer.classList.add(fxClass, 'tv-slide-layer-leaving');
            els.slideContent.appendChild(nextLayer);

            slideTransitionTimer = window.setTimeout(() => {
                existingLayer.remove();
                slideTransitionTimer = null;
            }, 720);
        } else {
            els.slideContent.innerHTML = '';
            els.slideContent.appendChild(nextLayer);
        }

        animateBalanceCounters(nextLayer);
    }

    function renderCurrentSlide() {
        const nowMs = clock.nowMs();
        const slides = getActivePlaylist(nowMs);
        const isPaused = isSimEnabled
            ? !previewAutoPlay
            : Boolean(snapshot.display_settings?.playlist_paused);
        root.classList.toggle('tv-playlist-paused', isPaused);

        const hasExistingLayer = Boolean(els.slideContent.querySelector('.tv-slide-layer'));

        if (slides.length === 0) {
            root.classList.remove('tv-is-poster');
            if (els.debugHiddenBadge) {
                els.debugHiddenBadge.classList.add('hidden');
            }
            lastActiveSlideSignature = '';
            renderSlideDots([], 0, 25);
            mountSlideLayer(renderFallbackArchHero(), 'tv-fx-depth-zoom', hasExistingLayer);
            syncDebugSlideOptions(slides);
            postPreviewState();
            return;
        }

        if (currentSlideIdx >= slides.length) {
            currentSlideIdx = 0;
        }

        const slide = slides[currentSlideIdx];
        const durationSec = slide.duration_seconds || snapshot.display_settings?.default_slide_duration_seconds || 25;
        lastActiveSlideSignature = computeDynamicSlideSignature(slide, nowMs);
        renderSlideDots(slides, currentSlideIdx, durationSec);
        syncDebugSlideOptions(slides);

        const isPoster = slide.type === 'gallery' && Boolean(slide.data?.media_url);
        root.classList.toggle('tv-is-poster', isPoster);
        if (els.debugHiddenBadge) {
            els.debugHiddenBadge.classList.toggle('hidden', !Boolean(slide.debug_hidden));
        }

        const fxClass = pickSlideTransitionClass(slide);
        mountSlideLayer(renderSlideHtml(slide), fxClass, hasExistingLayer);

        postPreviewState();
        scheduleNextSlide(durationSec);
    }

    function scheduleNextSlide(durationSec) {
        if (slideTimer) {
            window.clearTimeout(slideTimer);
        }
        const paused = isSimEnabled
            ? !previewAutoPlay
            : Boolean(snapshot.display_settings?.playlist_paused);
        root.classList.toggle('tv-playlist-paused', paused);

        const safeMs = Math.max(15, Math.min(90, Number(durationSec) || 25)) * 1000;
        slideTimer = window.setTimeout(() => {
            const currentlyPaused = isSimEnabled
                ? !previewAutoPlay
                : Boolean(snapshot.display_settings?.playlist_paused);
            const activeSlides = getActivePlaylist();
            if (!currentlyPaused && lastMode === 'NORMAL' && activeSlides.length > 1) {
                currentSlideIdx = (currentSlideIdx + 1) % activeSlides.length;
                renderCurrentSlide();
            } else {
                scheduleNextSlide(durationSec);
            }
        }, safeMs);
    }

    async function playPreAdhanBeepForEvent(eventKey, durationSec, isSimulatedPreAdhan, targetAtMs) {
        const started = await startAdhanBeepAlert(durationSec, { manual: false });
        if (started) {
            syncAdhanAudioHint(false);
            if (!isSimulatedPreAdhan) {
                await markAudioKeyPlayed(eventKey);
                client.sendAck('audio_played', snapshot.snapshot_version, eventKey);
            }
        } else {
            adhanPendingEvent = { eventKey, targetAtMs, isSimulatedPreAdhan };
            syncAdhanAudioHint(true);
            if (!isSimulatedPreAdhan) {
                client.sendAck('audio_unavailable', snapshot.snapshot_version, eventKey, 'Autoplay blocked');
            }
        }
    }

    async function maybeTriggerPreAdhanAudio(resolved, nowMs) {
        if (isPreviewMode) {
            return;
        }
        const isSimulatedPreAdhan = isDebugMode && previewSimMode === 'PRE_ADHAN';
        if (isDebugMode && previewSimMode !== 'LIVE' && !isSimulatedPreAdhan) {
            if (!isManualAdhanTest && (adhanBeepInterval !== null || adhanPendingEvent !== null)) {
                stopAdhanBeepAlert();
            }
            return;
        }

        if (resolved.mode !== 'PRE_ADHAN' && resolved.mode !== 'NORMAL') {
            if (!isManualAdhanTest && (adhanBeepInterval !== null || adhanPendingEvent !== null)) {
                stopAdhanBeepAlert();
            }
            return;
        }

        if (snapshot.prayer_schedule?.rules?.enabled_audio?.adhan_enabled === false) {
            return;
        }

        if (!isSimulatedPreAdhan && !clock.isClockTrustworthy()) {
            return;
        }

        const targetPrayer = resolved.mode === 'PRE_ADHAN'
            ? (resolved.activePrayer || resolved.nextPrayer)
            : resolved.nextPrayer;

        if (!targetPrayer) {
            return;
        }

        let targetAtMs = null;
        let msUntilAdhan = 0;

        if (isSimulatedPreAdhan) {
            msUntilAdhan = Math.max(0, Number(resolved.remainingSeconds || 0) * 1000);
            targetAtMs = nowMs + msUntilAdhan;
        } else if (typeof resolved.nextPrayerAtMs === 'number' && Number.isFinite(resolved.nextPrayerAtMs)) {
            targetAtMs = resolved.nextPrayerAtMs;
            msUntilAdhan = targetAtMs - nowMs;
        } else if (resolved.mode === 'PRE_ADHAN' && Number(resolved.remainingSeconds || 0) > 0) {
            msUntilAdhan = Number(resolved.remainingSeconds) * 1000;
            targetAtMs = nowMs + msUntilAdhan;
        }

        if (msUntilAdhan <= 500 || msUntilAdhan > (ADHAN_PRE_ALERT_LEAD_SECONDS * 1000) + 250) {
            return;
        }

        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
        const localDate = snapshot.prayer_schedule?.local_date || getLocalIsoDate(nowMs, tz);
        const eventKey = isSimulatedPreAdhan
            ? (resolved.stateEventKey || `debug:${targetPrayer}:PRE_ADHAN_10S:${Math.round(previewSimStartMs)}`)
            : `${localDate}:${targetPrayer}:PRE_ADHAN_10S`;

        if (triggeredAdhanAlertKeys.has(eventKey)) {
            return;
        }
        triggeredAdhanAlertKeys.add(eventKey);

        if (!isSimulatedPreAdhan && await hasPlayedAudioKey(eventKey)) {
            return;
        }

        const durationSec = Math.min(ADHAN_BEEP_DURATION_SECONDS, Math.max(1, msUntilAdhan / 1000));
        await playPreAdhanBeepForEvent(eventKey, durationSec, isSimulatedPreAdhan, targetAtMs);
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

        if (state.mode !== 'PRE_ADHAN' && state.mode !== 'NORMAL' && !isManualAdhanTest) {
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
        setArchCarouselPaused(state.mode !== 'NORMAL');
    }

    function updateClockAndState() {
        const nowMs = clock.nowMs();
        applyThemeAndTimeMode(nowMs);
        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
        const locale = (snapshot.display_settings?.display_language || 'id') === 'en' ? 'en-GB' : 'id-ID';
        const dateObj = new Date(nowMs);

        let rawSec = String(dateObj.getSeconds()).padStart(2, '0');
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
            rawSec = hmsParts.find((p) => p.type === 'second')?.value ?? rawSec;
            currentFormattedClock = `${normHour}:${rawMin}`;

            const rawGregorian = new Intl.DateTimeFormat(locale, {
                timeZone: tz,
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }).format(dateObj);
            if (els.gregorianDate) {
                els.gregorianDate.textContent = normalizeIndonesianWeekday(rawGregorian, locale);
            }
        } catch {
            currentFormattedClock = dateObj.toTimeString().slice(0, 5);
        }

        const [hh, mm] = currentFormattedClock.split(':');
        if (els.clockHour && els.clockMinute && hh && mm) {
            els.clockHour.textContent = hh;
            els.clockMinute.textContent = mm;
            if (els.clockSecond) {
                els.clockSecond.textContent = `:${rawSec}`;
            }
        } else if (els.clock) {
            els.clock.textContent = `${currentFormattedClock}:${rawSec}`;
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
        if (els.hijriDate) {
            els.hijriDate.textContent = sanitizeHijriDateText(resolvedHijri);
        }

        const rawResolved = resolveClientPrayerState(snapshot, nowMs);
        lastRealMode = rawResolved.mode;
        lastRealPrayer = rawResolved.activePrayer || null;
        const resolved = isSimEnabled ? resolveSimulatedPrayerState(rawResolved, nowMs) : rawResolved;
        renderPrayerRows(resolved);
        applyModeOverlays(resolved);
        maybeTriggerPreAdhanAudio(resolved, nowMs);
        syncDebugStatus();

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
            els.tickerTrack.dataset.renderedSig = '';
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
            const separator = String(snapshot.display_settings?.ticker_separator || '|');
            const sig = `${separator}::${items.map((i) => i.text).join('||')}`;
            const viewportWidth = els.tickerViewport?.clientWidth || els.footer.clientWidth || 1920;

            if (els.tickerTrack.dataset.renderedSig !== sig) {
                const isFirstRender = !els.tickerTrack.dataset.renderedSig;
                els.tickerTrack.dataset.renderedSig = sig;
                els.tickerTrack.innerHTML = items
                    .map((item) => `<span>${escapeHtml(item.text)}</span>`)
                    .join(`<span class="tv-ticker-sep" aria-hidden="true">${escapeHtml(separator)}</span>`);
                tickerOffset = isFirstRender ? 0 : viewportWidth;
                tickerPauseUntilMs = 0;
            }

            if (nowPerf >= tickerPauseUntilMs) {
                const speedPxPerSec = Math.max(18, Math.min(160, Number(snapshot.display_settings?.ticker_speed_px_per_sec || 55)));
                const widthScale = Math.max(0.25, viewportWidth / 1600);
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

    // Unlock shared AudioContext on first interaction and retry pending 10s pre-Adhan beep if autoplay was blocked
    const retryPendingPreAdhanAudio = () => {
        if (!adhanPendingEvent) {
            return;
        }
        const pending = adhanPendingEvent;
        adhanPendingEvent = null;
        if (lastMode !== 'PRE_ADHAN' && lastMode !== 'NORMAL') {
            syncAdhanAudioHint(false);
            return;
        }
        const remainingSec = typeof pending.targetAtMs === 'number' && Number.isFinite(pending.targetAtMs)
            ? (pending.targetAtMs - clock.nowMs()) / 1000
            : ADHAN_BEEP_DURATION_SECONDS;
        if (remainingSec <= 0.8) {
            syncAdhanAudioHint(false);
            return;
        }
        playPreAdhanBeepForEvent(
            pending.eventKey,
            Math.min(ADHAN_BEEP_DURATION_SECONDS, remainingSec),
            pending.isSimulatedPreAdhan,
            pending.targetAtMs,
        );
    };

    const onFirstAudioGesture = () => {
        unlockSharedAudio();
        retryPendingPreAdhanAudio();
    };
    window.addEventListener('pointerdown', onFirstAudioGesture, { passive: true });
    window.addEventListener('keydown', onFirstAudioGesture, { passive: true });
    if (els.adhanAudioHint) {
        els.adhanAudioHint.addEventListener('click', () => {
            unlockSharedAudio();
            retryPendingPreAdhanAudio();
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

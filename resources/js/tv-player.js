import {
    hasPlayedAudioKey,
    loadLatestSnapshot,
    markAudioKeyPlayed,
    precacheMediaUrls,
    saveSnapshot,
} from './modules/media-cache.js';
import {
    formatCountdown,
    MonotonicClock,
    resolveClientPrayerState,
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
    event: 'Kegiatan & Kajian',
    announcement: 'Pengumuman & Layanan',
    lelayu: 'Lelayu / Berita Duka',
    education: 'Edukasi Islam',
    friday_schedule: 'Jadwal Sholat Jumat',
    finance_summary: 'Laporan Keuangan',
    donation_instruction: 'Infak & Donasi',
    ramadan_activity: 'Kegiatan Ramadhan',
    ramadan_finance: 'Penerimaan Ramadhan',
    qurban: 'Informasi Qurban',
    phbi_countdown: 'Hitung Mundur PHBI',
    gallery: 'Galeri Masjid',
};

const DEFAULT_TV_LABELS_ID = {
    next_prayer: 'Sholat Berikutnya',
    current_badge: 'SEKARANG',
    next_badge: 'BERIKUTNYA',
    passed_badge: '✓ SELESAI',
    schedule_badge: 'Jadwal',
    finished_today: 'Selesai hari ini',
    schedule_unavailable: 'Jadwal belum tersedia',
    mosque_identity: 'Identitas Masjid',
    friday_khatib: 'Khatib',
    friday_imam: 'Imam',
    friday_muadzin: 'Muadzin',
    friday_bilal: 'Bilal',
    friday_theme: 'Tema Khutbah',
    income: 'Pemasukan',
    expense: 'Pengeluaran',
    closing_balance: 'Saldo Akhir',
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

    await saveSnapshot(snapshot);

    const isPublicMode = root.dataset.mode === 'public';
    const versionUrl = root.dataset.versionUrl || '';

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
    let isFetchingSnapshot = false;
    let slideTimer = null;
    let lastMode = 'NORMAL';
    let tickerOffset = 0;
    let tickerStaticIdx = 0;
    let lastTickerSwapMs = performance.now();

    const els = {
        logoWrap: document.getElementById('tvLogoWrap'),
        logoImg: document.getElementById('tvLogoImg'),
        mosqueName: document.getElementById('tvMosqueName'),
        mosqueAddress: document.getElementById('tvMosqueAddress'),
        mosqueContact: document.getElementById('tvMosqueContact'),
        clock: document.getElementById('tvClock'),
        gregorianDate: document.getElementById('tvGregorianDate'),
        hijriDate: document.getElementById('tvHijriDate'),
        nextPrayerName: document.getElementById('tvNextPrayerName'),
        nextPrayerCountdown: document.getElementById('tvNextPrayerCountdown'),
        slideContent: document.getElementById('tvSlideContent'),
        slideCategory: document.getElementById('tvSlideCategory'),
        slideCounter: document.getElementById('tvSlideCounter'),
        slideDots: document.getElementById('tvSlideProgressDots'),
        footer: document.getElementById('tvFooter'),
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
    };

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

    function applyMosqueHeader() {
        const m = snapshot.mosque || {};
        els.mosqueName.textContent = m.name || 'Masjid';
        els.mosqueAddress.textContent = m.short_address || '';

        if (m.contact) {
            els.mosqueContact.textContent = m.contact;
            els.mosqueContact.classList.remove('hidden');
        } else {
            els.mosqueContact.classList.add('hidden');
        }

        if (m.logo_url) {
            els.logoImg.src = m.logo_url;
            els.logoImg.onerror = () => els.logoWrap.classList.add('hidden');
            els.logoWrap.classList.remove('hidden');
            els.logoWrap.classList.add('flex');
        } else {
            els.logoWrap.classList.add('hidden');
        }

        const showTicker = snapshot.display_settings?.show_ticker !== false;
        els.footer.classList.toggle('hidden', !showTicker);
        root.classList.toggle('tv-no-ticker', !showTicker);

        const nextLabelEl = document.getElementById('tvNextPrayerLabel');
        if (nextLabelEl) {
            nextLabelEl.textContent = tvLabel('next_prayer');
        }
    }

    function renderPrayerRows(resolvedState) {
        const times = snapshot.prayer_schedule?.times || {};
        const utcObligatory = snapshot.prayer_schedule?.utc_obligatory || {};
        const verified = snapshot.prayer_schedule?.verification_status === 'verified';
        const nowMs = clock.nowMs();
        const obligatoryKeys = new Set(['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya']);

        for (const key of Object.keys(PRAYER_NAMES_ID)) {
            if (key === 'jumuah') continue;
            const row = document.querySelector(`[data-prayer-row="${key}"]`);
            const timeEl = document.querySelector(`[data-prayer-time="${key}"]`);
            const badgeEl = document.querySelector(`[data-prayer-badge="${key}"]`);
            if (!row || !timeEl || !badgeEl) continue;

            timeEl.textContent = verified && times[key] ? times[key] : '--:--';

            if (!obligatoryKeys.has(key)) {
                continue;
            }

            const isCurrent = resolvedState.activePrayer === key && resolvedState.mode !== 'NORMAL';
            const isNext = resolvedState.nextPrayer === key;
            const isActive = isCurrent || isNext;
            const prayerAtMs = utcObligatory[key] ? Date.parse(utcObligatory[key]) : NaN;
            const isPassed = verified && !isActive && !Number.isNaN(prayerAtMs) && prayerAtMs <= nowMs;

            row.classList.toggle('tv-prayer-card-active', isActive);
            row.classList.toggle('tv-prayer-card-passed', isPassed);

            if (isCurrent) {
                badgeEl.textContent = tvLabel('current_badge');
                badgeEl.classList.remove('invisible');
            } else if (isNext) {
                badgeEl.textContent = tvLabel('next_badge');
                badgeEl.classList.remove('invisible');
            } else if (isPassed) {
                badgeEl.textContent = tvLabel('passed_badge');
                badgeEl.classList.remove('invisible');
            } else {
                badgeEl.textContent = tvLabel('schedule_badge');
                badgeEl.classList.add('invisible');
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
            ? `<div class="tv-qris-box"><img src="${escapeHtml(pinned.qris_url)}" alt="QRIS ${escapeHtml(pinned.recipient_name)}"></div>`
            : '';

        if (slide.type === 'education') {
            return `
                <div class="flex flex-col justify-between h-full gap-5">
                    <div class="space-y-4">
                        <h2 class="tv-slide-heading">${escapeHtml(slide.title)}</h2>
                        ${d.arabic_text ? `<p class="tv-arabic text-right bg-[var(--color-surface-subtle)] p-6 rounded-2xl border border-[var(--color-border-subtle)]" dir="rtl" lang="ar">${escapeHtml(d.arabic_text)}</p>` : ''}
                        <p class="tv-slide-body">"${escapeHtml(d.translation)}"</p>
                    </div>
                    <div class="tv-slide-meta pt-4 border-t border-[var(--color-border-subtle)] flex flex-wrap justify-between gap-2">
                        <span>${escapeHtml(d.source_name)} — ${escapeHtml(d.reference)}</span>
                        ${d.grade ? `<span>${escapeHtml(tvLabel('grade_label'))}: ${escapeHtml(d.grade)}</span>` : ''}
                    </div>
                </div>
            `;
        }

        if (slide.type === 'friday_schedule') {
            return `
                <div class="flex flex-col justify-between h-full gap-5">
                    <div>
                        <h2 class="tv-slide-heading mb-2">${escapeHtml(slide.title)}</h2>
                        <p class="tv-slide-meta text-[var(--color-brand-primary)]">${escapeHtml(formatIsoDateForLocale(d.friday_date, activeLocaleTag()))} ${d.khutbah_time ? `· ${escapeHtml(tvLabel('khutbah_short'))} ${escapeHtml(d.khutbah_time)}` : ''}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="p-5 rounded-2xl bg-[var(--color-surface-subtle)] border border-[var(--color-border-subtle)]"><p class="text-lg font-bold text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('friday_khatib'))}</p><p class="text-3xl font-bold">${escapeHtml(d.khatib_name)}</p></div>
                        <div class="p-5 rounded-2xl bg-[var(--color-surface-subtle)] border border-[var(--color-border-subtle)]"><p class="text-lg font-bold text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('friday_imam'))}</p><p class="text-3xl font-bold">${escapeHtml(d.imam_name)}</p></div>
                        <div class="p-5 rounded-2xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]"><p class="text-lg font-bold text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('friday_muadzin'))}</p><p class="text-2xl font-bold">${escapeHtml(d.muadzin_name)}</p></div>
                        ${d.bilal_name ? `<div class="p-5 rounded-2xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]"><p class="text-lg font-bold text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('friday_bilal'))}</p><p class="text-2xl font-bold">${escapeHtml(d.bilal_name)}</p></div>` : ''}
                    </div>
                    <p class="tv-slide-body font-bold">${escapeHtml(tvLabel('friday_theme'))}: ${escapeHtml(d.khutbah_theme)}</p>
                </div>
            `;
        }

        if (slide.type === 'finance_summary') {
            const accRows = (d.accounts || []).slice(0, 4).map((a) => `
                <div class="flex items-center justify-between py-2 border-b border-[var(--color-border-subtle)] text-2xl">
                    <span class="font-bold">${escapeHtml(a.name)}</span>
                    <span class="font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(a.formatted?.closing_balance || '')}</span>
                </div>
            `).join('');

            return `
                <div class="flex flex-col justify-between h-full gap-4">
                    <div>
                        <h2 class="tv-slide-heading">${escapeHtml(slide.title)}</h2>
                        <p class="tv-slide-meta text-[var(--color-brand-primary)]">${escapeHtml(d.period_label)}</p>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div class="p-5 rounded-2xl bg-[var(--color-surface-subtle)]"><p class="text-lg font-bold text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('income'))}</p><p class="text-3xl font-bold tabular-nums text-[var(--color-success-fg)]">${escapeHtml(d.total_income)}</p></div>
                        <div class="p-5 rounded-2xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]"><p class="text-lg font-bold text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('expense'))}</p><p class="text-3xl font-bold tabular-nums text-[var(--color-danger-fg)]">${escapeHtml(d.total_expense)}</p></div>
                        <div class="p-5 rounded-2xl bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]"><p class="text-lg font-bold text-[var(--color-brand-on-primary)]/80">${escapeHtml(tvLabel('closing_balance'))}</p><p class="text-3xl font-bold tabular-nums">${escapeHtml(d.closing_balance)}</p></div>
                    </div>
                    <div>${accRows}</div>
                </div>
            `;
        }

        if (slide.type === 'donation_instruction') {
            return `
                <div class="flex items-center justify-between gap-8 h-full">
                    <div class="space-y-4 min-w-0 flex-1">
                        <h2 class="tv-slide-heading">${escapeHtml(slide.title)}</h2>
                        <p class="text-3xl font-bold text-[var(--color-brand-primary)]">${escapeHtml(d.recipient_name)}</p>
                        ${d.bank_name ? `<p class="tv-slide-body font-bold">${escapeHtml(d.bank_name)} — <span class="tabular-nums">${escapeHtml(d.account_number)}</span></p>` : ''}
                        ${d.account_holder ? `<p class="tv-slide-meta">${escapeHtml(tvLabel('account_holder_prefix'))} ${escapeHtml(d.account_holder)}</p>` : ''}
                        <p class="tv-slide-body">${escapeHtml(d.instruction_text)}</p>
                    </div>
                    ${d.qris_url ? `<div class="tv-qris-box"><img src="${escapeHtml(d.qris_url)}" alt="QRIS ${escapeHtml(d.recipient_name)}"></div>` : ''}
                </div>
            `;
        }

        if (slide.type === 'qurban') {
            return `
                <div class="flex flex-col justify-between h-full gap-5">
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="tv-slide-heading">${escapeHtml(slide.title)}</h2>
                        ${d.days_until_eid !== null ? `<span class="px-6 py-3 rounded-2xl bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] text-3xl font-bold tabular-nums">${d.days_until_eid === 0 ? escapeHtml(tvLabel('today')) : `H-${d.days_until_eid}`}</span>` : ''}
                    </div>
                    <div class="grid grid-cols-2 gap-5">
                        <div class="p-6 rounded-2xl bg-[var(--color-surface-subtle)] border-2 border-[var(--color-brand-primary)]">
                            <p class="text-xl font-bold text-[var(--color-ink-secondary)]">${escapeHtml(tvLabel('received_cows'))}</p>
                            <p class="text-6xl font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(d.received_cows)} ${escapeHtml(tvLabel('cows_unit'))}</p>
                            ${d.target_cows ? `<p class="text-lg font-bold text-[var(--color-ink-muted)] mt-2">${escapeHtml(tvLabel('target_label'))}: ${escapeHtml(d.target_cows)} ${escapeHtml(tvLabel('cows_unit').toLowerCase())}</p>` : ''}
                        </div>
                        <div class="p-6 rounded-2xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] space-y-2">
                            ${d.slaughter_starts_at ? `<p class="text-2xl font-bold">${escapeHtml(tvLabel('slaughter_label'))}: ${escapeHtml(d.slaughter_starts_at)}</p>` : ''}
                            ${d.venue ? `<p class="text-xl">${escapeHtml(d.venue)}</p>` : ''}
                            ${d.distribution_starts_at ? `<p class="text-2xl font-bold pt-2">${escapeHtml(tvLabel('distribution_label'))}: ${escapeHtml(d.distribution_starts_at)}</p>` : ''}
                            ${d.distribution_info ? `<p class="text-xl text-[var(--color-ink-secondary)]">${escapeHtml(d.distribution_info)}</p>` : ''}
                        </div>
                    </div>
                </div>
            `;
        }

        if (slide.type === 'ramadan_activity' || slide.type === 'ramadan_finance') {
            const itemsHtml = slide.type === 'ramadan_activity'
                ? (d.activities || []).slice(0, 4).map((a) => `
                    <div class="p-4 rounded-xl bg-[var(--color-surface-subtle)] flex items-center justify-between gap-4">
                        <div><p class="text-2xl font-bold">${escapeHtml(a.title)}</p><p class="text-xl text-[var(--color-ink-secondary)]">${escapeHtml(a.speaker_name || '')}</p></div>
                        <span class="text-2xl font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(formatIsoDateForLocale(a.date, activeLocaleTag()))} · ${escapeHtml(a.time)}</span>
                    </div>`).join('')
                : (d.categories || []).map((c) => `
                    <div class="p-4 rounded-xl bg-[var(--color-surface-subtle)] flex items-center justify-between gap-4">
                        <span class="text-2xl font-bold">${escapeHtml(c.name)}</span>
                        <span class="text-3xl font-bold tabular-nums text-[var(--color-brand-primary)]">${escapeHtml(c.formatted_total)}</span>
                    </div>`).join('');

            return `
                <div class="flex flex-col justify-between h-full gap-4">
                    <h2 class="tv-slide-heading">${escapeHtml(slide.title)}</h2>
                    <div class="space-y-3">${itemsHtml}</div>
                </div>
            `;
        }

        if (slide.type === 'phbi_countdown') {
            return `
                <div class="flex flex-col items-center justify-center text-center h-full gap-5">
                    <p class="text-2xl font-bold text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('phbi_label'))}</p>
                    <h2 class="tv-slide-heading">${escapeHtml(slide.title)}</h2>
                    <p class="text-7xl font-bold tabular-nums text-[var(--color-brand-primary)]">${d.is_today ? escapeHtml(tvLabel('today')) : `${d.days_remaining} ${escapeHtml(tvLabel('days_remaining'))}`}</p>
                    <p class="tv-slide-meta">${escapeHtml(formatIsoDateForLocale(d.event_date, activeLocaleTag()))} ${d.hijri_reference ? `· ${escapeHtml(d.hijri_reference)}` : ''}</p>
                </div>
            `;
        }

        if (slide.type === 'gallery' && d.media_url) {
            return `
                <div class="flex flex-col h-full gap-3">
                    <h2 class="text-3xl font-bold">${escapeHtml(slide.title)}</h2>
                    <div class="flex-1 min-h-0 rounded-2xl overflow-hidden bg-[var(--color-canvas)] flex items-center justify-center">
                        ${d.kind === 'video'
                            ? `<video src="${escapeHtml(d.media_url)}" autoplay muted playsinline class="w-full h-full object-contain"></video>`
                            : `<img src="${escapeHtml(d.media_url)}" alt="${escapeHtml(slide.title)}" class="w-full h-full ${d.crop_mode === 'cover' ? 'object-cover' : 'object-contain'}">`}
                    </div>
                </div>
            `;
        }

        // Default structured card: Event, Announcement, Lelayu
        return `
            <div class="flex items-stretch justify-between gap-6 h-full min-h-0">
                <div class="flex-1 min-w-0 flex flex-col justify-between gap-4">
                    <div class="space-y-3">
                        <h2 class="tv-slide-heading">${escapeHtml(slide.title)}</h2>
                        ${d.speaker_name ? `<p class="text-3xl font-bold text-[var(--color-brand-primary)]">${escapeHtml(d.speaker_name)}</p>` : ''}
                        ${d.theme ? `<p class="tv-slide-body font-bold">${escapeHtml(d.theme)}</p>` : ''}
                        ${d.body || d.description ? `<p class="tv-slide-body line-clamp-5">${escapeHtml((d.body || d.description).replace(/<[^>]+>/g, ''))}</p>` : ''}
                    </div>
                    <div class="tv-slide-meta pt-3 border-t border-[var(--color-border-subtle)] flex flex-wrap gap-6">
                        ${d.starts_at_local ? `<span>${escapeHtml(tvLabel('time_label'))}: ${escapeHtml(d.starts_at_local)}</span>` : ''}
                        ${d.venue ? `<span>${escapeHtml(tvLabel('location_label'))}: ${escapeHtml(d.venue)}</span>` : ''}
                        ${d.public_contact ? `<span>${escapeHtml(tvLabel('contact_label'))}: ${escapeHtml(d.public_contact)}</span>` : ''}
                    </div>
                </div>
                ${d.poster_url ? `<div class="w-[38%] min-h-0 rounded-2xl overflow-hidden border border-[var(--color-border-subtle)] bg-[var(--color-canvas)] flex items-center justify-center"><img src="${escapeHtml(d.poster_url)}" alt="${escapeHtml(slide.title)}" class="max-w-full max-h-full ${d.crop_mode === 'cover' ? 'object-cover w-full h-full' : 'object-contain'}"></div>` : pinnedBlock}
            </div>
        `;
    }

    function renderCurrentSlide() {
        const slides = snapshot.playlist || [];
        if (slides.length === 0) {
            els.slideCategory.textContent = tvLabel('mosque_identity');
            els.slideCounter.textContent = '';
            els.slideDots.innerHTML = '';
            els.slideContent.innerHTML = `
                <div class="my-auto text-center space-y-4">
                    <h2 class="tv-slide-heading">${escapeHtml(snapshot.mosque?.name || 'Masjid')}</h2>
                    <p class="tv-slide-body">${escapeHtml(snapshot.mosque?.short_address || '')}</p>
                </div>
            `;
            return;
        }

        if (currentSlideIdx >= slides.length) {
            currentSlideIdx = 0;
        }

        const slide = slides[currentSlideIdx];
        els.slideContent.style.opacity = '0';

        window.setTimeout(() => {
            els.slideContent.innerHTML = renderSlideHtml(slide);
            els.slideCategory.textContent = slideTypeLabel(slide.type);
            els.slideCounter.textContent = `${currentSlideIdx + 1} / ${slides.length}`;
            els.slideDots.innerHTML = slides.slice(0, 12).map((_, idx) =>
                `<span class="h-2.5 rounded-full transition-all ${idx === currentSlideIdx ? 'w-7 bg-[var(--color-brand-primary)]' : 'w-2.5 bg-[var(--color-border-strong)]'}"></span>`
            ).join('');

            const imgs = els.slideContent.querySelectorAll('img');
            imgs.forEach((img) => {
                img.addEventListener('error', () => {
                    img.style.display = 'none';
                    client.sendAck('asset_failed', snapshot.snapshot_version, null, img.src.slice(0, 180));
                });
            });

            els.slideContent.style.opacity = '1';
        }, 180);

        scheduleNextSlide(slide.duration_seconds || snapshot.display_settings?.default_slide_duration_seconds || 25);
    }

    function scheduleNextSlide(durationSec) {
        if (slideTimer) {
            window.clearTimeout(slideTimer);
        }
        const safeMs = Math.max(15, Math.min(90, Number(durationSec) || 25)) * 1000;
        slideTimer = window.setTimeout(() => {
            const paused = Boolean(snapshot.display_settings?.playlist_paused);
            if (!paused && lastMode === 'NORMAL' && (snapshot.playlist || []).length > 1) {
                currentSlideIdx = (currentSlideIdx + 1) % snapshot.playlist.length;
                renderCurrentSlide();
            } else {
                scheduleNextSlide(durationSec);
            }
        }, safeMs);
    }

    async function maybePlayAdhanAudio(eventKey) {
        if (!clock.isClockTrustworthy()) {
            return;
        }
        if (snapshot.prayer_schedule?.rules?.enabled_audio?.adhan_enabled === false) {
            return;
        }
        if (await hasPlayedAudioKey(eventKey)) {
            return;
        }
        await markAudioKeyPlayed(eventKey);

        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            const ctx = new AudioCtx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(440, ctx.currentTime);
            gain.gain.setValueAtTime(0.12, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 1.2);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 1.2);
            client.sendAck('audio_played', snapshot.snapshot_version, eventKey);
        } catch {
            client.sendAck('audio_unavailable', snapshot.snapshot_version, eventKey, 'Autoplay blocked');
        }
    }

    function applyModeOverlays(state) {
        els.worshipOverlay.classList.add('hidden');
        els.dimOverlay.classList.add('hidden');
        els.emergencyOverlay.classList.add('hidden');

        if (state.mode === 'EMERGENCY' && state.emergency) {
            els.emergencyTitle.textContent = state.emergency.title;
            els.emergencyBody.textContent = state.emergency.body;
            els.emergencyExpiry.textContent = `${tvLabel('active_until')} ${new Date(state.emergency.ends_at).toLocaleTimeString(activeLocaleTag(), { hour: '2-digit', minute: '2-digit' })}`;
            els.emergencyOverlay.classList.remove('hidden');
            if (lastMode !== 'EMERGENCY') {
                client.sendAck('emergency_displayed', snapshot.snapshot_version, state.emergency.id);
            }
        } else if (state.mode === 'SALAH_DIM' || state.mode === 'JUMUAH_DIM') {
            els.dimOverlay.classList.remove('hidden');
            const showDimClock = Boolean(snapshot.prayer_schedule?.rules?.show_dim_clock);
            els.dimClock.classList.toggle('hidden', !showDimClock);
            if (showDimClock) {
                els.dimClock.textContent = els.clock.textContent;
            }
        } else if (state.mode === 'PRE_ADHAN') {
            const pName = prayerNameLabel(state.activePrayer);
            els.overlaySubtitle.textContent = tvLabel('pre_adhan_subtitle');
            els.overlayTitle.textContent = `${tvLabel('pre_adhan_title_prefix')} ${pName} ${tvLabel('pre_adhan_title_suffix')}`;
            els.overlayCountdown.textContent = formatCountdown(state.remainingSeconds);
            els.overlayCountdown.classList.remove('hidden');
            els.overlayInstruction.textContent = tvLabel('pre_adhan_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            els.worshipOverlay.classList.remove('hidden');
        } else if (state.mode === 'ADHAN') {
            const pName = prayerNameLabel(state.activePrayer);
            els.overlaySubtitle.textContent = tvLabel('adhan_subtitle');
            els.overlayTitle.textContent = `${tvLabel('adhan_title_prefix')} ${pName}`;
            els.overlayCountdown.classList.add('hidden');
            els.overlayInstruction.textContent = tvLabel('adhan_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            els.worshipOverlay.classList.remove('hidden');
            if (lastMode !== 'ADHAN' && state.stateEventKey) {
                maybePlayAdhanAudio(state.stateEventKey);
            }
        } else if (state.mode === 'IQAMAH') {
            const pName = prayerNameLabel(state.activePrayer);
            els.overlaySubtitle.textContent = `${tvLabel('iqamah_subtitle_prefix')} ${pName}`;
            els.overlayTitle.textContent = '';
            els.overlayCountdown.textContent = formatCountdown(state.remainingSeconds);
            els.overlayCountdown.classList.remove('hidden');
            els.overlayInstruction.textContent = tvLabel('iqamah_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            els.worshipOverlay.classList.remove('hidden');
        } else if (state.mode === 'JUMUAH_KHUTBAH') {
            els.overlaySubtitle.textContent = tvLabel('khutbah_subtitle');
            els.overlayTitle.textContent = tvLabel('khutbah_title');
            els.overlayCountdown.classList.add('hidden');
            els.overlayInstruction.textContent = tvLabel('khutbah_instruction');
            els.overlayMeta.textContent = snapshot.mosque?.name || '';
            els.worshipOverlay.classList.remove('hidden');
        }

        lastMode = state.mode;
    }

    function updateClockAndState() {
        const nowMs = clock.nowMs();
        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
        const locale = (snapshot.display_settings?.display_language || 'id') === 'en' ? 'en-GB' : 'id-ID';
        const dateObj = new Date(nowMs);

        try {
            els.clock.textContent = new Intl.DateTimeFormat('en-GB', {
                timeZone: tz,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
            }).format(dateObj);

            els.gregorianDate.textContent = new Intl.DateTimeFormat(locale, {
                timeZone: tz,
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }).format(dateObj);
        } catch {
            els.clock.textContent = dateObj.toTimeString().slice(0, 8);
        }

        els.hijriDate.textContent = snapshot.calendar?.hijri_date || '';

        const resolved = resolveClientPrayerState(snapshot, nowMs);
        renderPrayerRows(resolved);
        applyModeOverlays(resolved);
    }

    function stepTicker(nowPerf) {
        const items = snapshot.running_text || [];
        if (items.length === 0 || lastMode !== 'NORMAL') {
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
            const fullText = items.map((i) => i.text).join('   |   ');
            if (els.tickerTrack.dataset.renderedText !== fullText) {
                els.tickerTrack.dataset.renderedText = fullText;
                els.tickerTrack.textContent = fullText;
                tickerOffset = els.footer.clientWidth;
            }
            const speedPxPerSec = Math.max(18, Math.min(36, Number(snapshot.display_settings?.ticker_speed_px_per_sec || 28)));
            tickerOffset -= speedPxPerSec / 60;
            if (tickerOffset < -els.tickerTrack.scrollWidth - 40) {
                tickerOffset = els.footer.clientWidth;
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

            clock.sync(latest.server_now);
            const versionChanged = latest.snapshot_version !== snapshot.snapshot_version;
            const checksumChanged = String(latest.checksum ?? '') !== lastChecksum;
            const newEmergencyKey = latest.emergency_override ? `${latest.emergency_override.id}` : '';
            const emergencyChanged = newEmergencyKey !== lastEmergencyKey;
            const newSkipNonce = Number(latest.display_settings?.skip_nonce ?? 0);
            const skipTriggered = newSkipNonce > lastSkipNonce;
            const newLocalDate = String(latest.prayer_schedule?.local_date ?? '');

            snapshot = latest;
            lastChecksum = String(snapshot.checksum ?? '');
            lastEmergencyKey = newEmergencyKey;
            lastLocalDate = newLocalDate;

            await saveSnapshot(snapshot);
            precacheMediaUrls(collectMediaUrls(snapshot));
            applyMosqueHeader();
            updateClockAndState();

            if (skipTriggered && (snapshot.playlist || []).length > 1) {
                lastSkipNonce = newSkipNonce;
                currentSlideIdx = (currentSlideIdx + 1) % snapshot.playlist.length;
                renderCurrentSlide();
            } else if (versionChanged || checksumChanged || emergencyChanged) {
                lastSkipNonce = newSkipNonce;
                if (currentSlideIdx >= (snapshot.playlist || []).length) {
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
                credentials: 'same-origin',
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
            current_prayer_state: lastMode,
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

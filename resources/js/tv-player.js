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
    friday_schedule: 'Jadwal Sholat Jumat',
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
    ramadan_activity: 'Kegiatan Ramadhan',
    ramadan_finance: 'Penerimaan Ramadhan',
    qurban: 'Informasi Qurban',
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

function formatDayDateForLocale(isoDate, localeTag) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(String(isoDate))) {
        return String(isoDate ?? '');
    }
    try {
        const [y, m, d] = String(isoDate).split('-').map(Number);
        const dt = new Date(Date.UTC(y, m - 1, d, 12, 0, 0));
        return new Intl.DateTimeFormat(localeTag, {
            timeZone: 'UTC',
            weekday: 'long',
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
    let lastTickerFrameMs = null;
    let tickerPauseUntilMs = 0;
    let quoteIdx = 0;
    let lastQuoteSwapMs = performance.now();

    const els = {
        stageBackdrop: document.getElementById('tvStageBackdrop'),
        main: document.getElementById('tvMain'),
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
        quoteBar: document.getElementById('tvQuoteBar'),
        quoteText: document.getElementById('tvQuoteText'),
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

        updateQuoteBar(true);
    }

    function updateQuoteBar(force = false) {
        if (!els.quoteBar || !els.quoteText) {
            return;
        }
        const eduSlides = (snapshot.playlist || [])
            .filter((s) => s.type === 'education' && String(s.data?.translation || '').trim() !== '')
            .map((s) => {
                const tr = String(s.data.translation).trim();
                const ref = String(s.data.reference || s.data.source_name || '').trim();
                return ref ? `“${tr}” (${ref})` : `“${tr}”`;
            })
            .sort((a, b) => a.length - b.length);

        if (eduSlides.length === 0) {
            els.quoteText.textContent = '';
            els.quoteBar.classList.add('hidden');
            els.quoteBar.classList.remove('flex');
            return;
        }

        els.quoteBar.classList.remove('hidden');
        els.quoteBar.classList.add('flex');
        const nowPerf = performance.now();
        if (force || els.quoteText.textContent === '' || nowPerf - lastQuoteSwapMs >= 20000) {
            quoteIdx = quoteIdx % eduSlides.length;
            els.quoteText.textContent = eduSlides[quoteIdx];
            quoteIdx = (quoteIdx + 1) % eduSlides.length;
            lastQuoteSwapMs = nowPerf;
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
            const countdownEl = document.querySelector(`[data-prayer-countdown="${key}"]`);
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

            if (countdownEl) {
                if (isActive && verified) {
                    const sec = isCurrent && resolvedState.remainingSeconds > 0
                        ? resolvedState.remainingSeconds
                        : (resolvedState.nextPrayerAtMs ? Math.max(0, Math.ceil((resolvedState.nextPrayerAtMs - nowMs) / 1000)) : 0);
                    countdownEl.textContent = `-${formatCountdown(sec, true)}`;
                    countdownEl.classList.remove('invisible');
                } else {
                    countdownEl.textContent = '--:--:--';
                    countdownEl.classList.add('invisible');
                }
            }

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
            const upcomingRows = (d.upcoming || [])
                .filter((u) => u.friday_date && u.friday_date !== d.friday_date)
                .slice(0, 3);

            const upcomingColsClass = upcomingRows.length === 1 ? 'grid-cols-1' : (upcomingRows.length === 2 ? 'grid-cols-2' : 'grid-cols-3');
            const upcomingHtml = upcomingRows.length > 0
                ? `
                    <div class="tv-upcoming-box bg-[var(--color-surface)]">
                        <p class="tv-text-label font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('friday_upcoming'))}</p>
                        <div class="grid ${upcomingColsClass} tv-gap-sm">
                            ${upcomingRows.map((u) => `
                                <div class="tv-upcoming-item min-w-0 bg-[var(--color-surface-subtle)]">
                                    <p class="tv-text-label font-bold text-[var(--color-brand-primary)]">${escapeHtml(formatIsoDateForLocale(u.friday_date, localeTag))}</p>
                                    <p class="tv-text-md truncate font-bold text-[var(--color-ink-primary)]">${escapeHtml(u.khatib_name)}</p>
                                    <p class="tv-text-label truncate font-semibold text-[var(--color-ink-secondary)]">${escapeHtml(tvLabel('friday_muadzin'))}: ${escapeHtml(u.muadzin_name)}</p>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                `
                : (d.notes ? `<p class="tv-slide-meta font-medium text-[var(--color-ink-secondary)]">${escapeHtml(d.notes)}</p>` : '');

            return `
                <div class="flex h-full min-h-0 flex-col justify-between tv-gap-md">
                    <div class="flex flex-wrap items-baseline justify-between tv-gap-sm">
                        <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                        <span class="tv-slide-date-pill bg-[var(--color-surface-subtle)] font-bold text-[var(--color-brand-primary)]">${escapeHtml(formatDayDateForLocale(d.friday_date, localeTag))}</span>
                    </div>
                    <div class="grid flex-1 min-h-0 grid-cols-2 tv-gap-md items-stretch">
                        <div class="tv-card-pad tv-card-pad-accent flex min-w-0 flex-col justify-center bg-[var(--color-surface)] tv-gap-sm">
                            <p class="tv-text-kicker font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">${escapeHtml(tvLabel('friday_khatib'))}</p>
                            <p class="tv-friday-officer font-bold text-[var(--color-ink-primary)]">${escapeHtml(d.khatib_name)}</p>
                        </div>
                        <div class="tv-card-pad flex min-w-0 flex-col justify-center bg-[var(--color-surface)] tv-gap-sm">
                            <p class="tv-text-kicker font-bold uppercase tracking-wide text-[var(--color-ink-secondary)]">${escapeHtml(tvLabel('friday_muadzin'))}</p>
                            <p class="tv-friday-officer font-bold text-[var(--color-ink-primary)]">${escapeHtml(d.muadzin_name)}</p>
                        </div>
                    </div>
                    ${upcomingHtml}
                </div>
            `;
        }

        if (slide.type === 'finance_summary') {
            const localeTag = activeLocaleTag();
            const incomeRows = (d.income_entries || []).slice(0, 5);
            const expenseRows = (d.expense_entries || []).slice(0, 5);

            const renderFinanceTable = (title, rows, totalFormatted, toneClass) => `
                <div class="tv-fin-panel flex min-h-0 min-w-0 flex-col justify-between bg-[var(--color-surface)]">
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
                                            <td class="whitespace-nowrap font-semibold tabular-nums text-[var(--color-ink-secondary)]">${escapeHtml(formatShortDateForLocale(r.date, localeTag))}</td>
                                            <td class="tv-fin-desc font-medium text-[var(--color-ink-primary)]">${escapeHtml(r.description)}</td>
                                            <td class="whitespace-nowrap text-right font-bold tabular-nums ${toneClass}">${escapeHtml(r.formatted_amount)}</td>
                                        </tr>
                                    `).join('')
                                    : `<tr><td colspan="3" class="text-center font-medium text-[var(--color-ink-muted)]">${escapeHtml(tvLabel('no_entries'))}</td></tr>`
                                }
                            </tbody>
                        </table>
                    </div>
                    <div class="tv-fin-total flex items-center justify-between font-bold">
                        <span>${escapeHtml(tvLabel('total_col'))} ${escapeHtml(title)}</span>
                        <span class="tabular-nums ${toneClass}">${escapeHtml(totalFormatted || 'Rp 0')}</span>
                    </div>
                </div>
            `;

            return `
                <div class="flex h-full min-h-0 flex-col tv-gap-sm">
                    <div class="flex flex-wrap items-center justify-between tv-gap-sm shrink-0">
                        <div class="min-w-0">
                            <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(slide.title)}</h2>
                            <p class="tv-slide-meta font-bold text-[var(--color-brand-primary)]">${escapeHtml(d.period_label || '')}</p>
                        </div>
                        <div class="tv-fin-balance-pill bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] font-bold">
                            <span class="tv-text-label uppercase opacity-80">${escapeHtml(tvLabel('closing_balance'))}: </span>
                            <span class="tabular-nums">${escapeHtml(d.closing_balance || 'Rp 0')}</span>
                        </div>
                    </div>
                    <div class="grid flex-1 min-h-0 grid-cols-2 tv-gap-md">
                        ${renderFinanceTable(tvLabel('income'), incomeRows, d.total_income, 'text-[var(--color-success-fg)]')}
                        ${renderFinanceTable(tvLabel('expense'), expenseRows, d.total_expense, 'text-[var(--color-danger-fg)]')}
                    </div>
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
                ${d.poster_url ? `<div class="tv-slide-poster flex w-[38%] min-h-0 shrink-0 items-center justify-center overflow-hidden bg-[var(--color-canvas)]"><img src="${escapeHtml(d.poster_url)}" alt="${escapeHtml(slide.title)}" class="max-h-full max-w-full ${d.crop_mode === 'cover' ? 'h-full w-full object-cover' : 'object-contain'}"></div>` : pinnedBlock}
            </div>
        `;
    }

    function renderCurrentSlide() {
        const slides = snapshot.playlist || [];
        if (slides.length === 0) {
            if (els.stageBackdrop) els.stageBackdrop.innerHTML = '';
            root.classList.remove('tv-is-gallery');
            els.slideCategory.textContent = tvLabel('mosque_identity');
            els.slideCounter.textContent = '';
            els.slideDots.innerHTML = '';
            els.slideContent.innerHTML = `
                <div class="flex h-full min-h-0 flex-col items-center justify-center text-center tv-gap-md">
                    <h2 class="tv-slide-heading font-bold text-[var(--color-ink-primary)]">${escapeHtml(snapshot.mosque?.name || 'Masjid')}</h2>
                    <p class="tv-slide-body font-medium text-[var(--color-ink-secondary)]">${escapeHtml(snapshot.mosque?.short_address || '')}</p>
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
            const isPoster = slide.type === 'gallery' && Boolean(slide.data?.media_url);
            if (els.stageBackdrop) {
                els.stageBackdrop.innerHTML = '';
            }
            root.classList.remove('tv-is-gallery');
            root.classList.toggle('tv-is-poster', isPoster);
            els.slideContent.innerHTML = renderSlideHtml(slide);
            els.slideCategory.textContent = isPoster ? (slide.title || slideTypeLabel(slide.type)) : slideTypeLabel(slide.type);

            els.slideCounter.textContent = `${currentSlideIdx + 1} / ${slides.length}`;
            els.slideDots.innerHTML = slides.slice(0, 12).map((_, idx) =>
                `<span class="tv-slide-dot rounded-full bg-[var(--color-border-strong)] transition-all duration-200 ${idx === currentSlideIdx ? 'tv-slide-dot-active' : ''}"></span>`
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

    function setOverlayVisible(el, visible) {
        if (!el) return;
        el.classList.toggle('hidden', !visible);
        el.classList.toggle('flex', visible);
    }

    function applyModeOverlays(state) {
        setOverlayVisible(els.worshipOverlay, false);
        setOverlayVisible(els.dimOverlay, false);
        setOverlayVisible(els.emergencyOverlay, false);

        if (state.mode === 'EMERGENCY' && state.emergency) {
            els.emergencyTitle.textContent = state.emergency.title;
            els.emergencyBody.textContent = state.emergency.body;
            els.emergencyExpiry.textContent = `${tvLabel('active_until')} ${new Date(state.emergency.ends_at).toLocaleTimeString(activeLocaleTag(), { hour: '2-digit', minute: '2-digit' })}`;
            setOverlayVisible(els.emergencyOverlay, true);
            if (lastMode !== 'EMERGENCY') {
                client.sendAck('emergency_displayed', snapshot.snapshot_version, state.emergency.id);
            }
        } else if (state.mode === 'SALAH_DIM' || state.mode === 'JUMUAH_DIM') {
            setOverlayVisible(els.dimOverlay, true);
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
        const tz = snapshot.calendar?.timezone || 'Asia/Jakarta';
        const locale = (snapshot.display_settings?.display_language || 'id') === 'en' ? 'en-GB' : 'id-ID';
        const dateObj = new Date(nowMs);

        try {
            els.clock.textContent = new Intl.DateTimeFormat('en-GB', {
                timeZone: tz,
                hour: '2-digit',
                minute: '2-digit',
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
            els.clock.textContent = dateObj.toTimeString().slice(0, 5);
        }

        els.hijriDate.textContent = snapshot.calendar?.hijri_date || '';

        const resolved = resolveClientPrayerState(snapshot, nowMs);
        renderPrayerRows(resolved);
        applyModeOverlays(resolved);
        updateQuoteBar(false);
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
            if (els.tickerTrack.dataset.renderedText !== fullText) {
                const isFirstRender = !els.tickerTrack.dataset.renderedText;
                els.tickerTrack.dataset.renderedText = fullText;
                els.tickerTrack.textContent = fullText;
                tickerOffset = isFirstRender ? 0 : els.footer.clientWidth;
                tickerPauseUntilMs = 0;
            }

            if (nowPerf >= tickerPauseUntilMs) {
                const speedPxPerSec = Math.max(18, Math.min(160, Number(snapshot.display_settings?.ticker_speed_px_per_sec || 55)));
                const widthScale = Math.max(0.25, (els.footer.clientWidth || 1920) / 1920);
                tickerOffset -= speedPxPerSec * widthScale * dtSec;
                if (tickerOffset < -els.tickerTrack.scrollWidth - 40 * widthScale) {
                    tickerOffset = els.footer.clientWidth;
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

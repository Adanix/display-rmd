const OBLIGATORY_ORDER = ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'];

export class MonotonicClock {
    constructor(serverNowIso) {
        this.anchorServerMs = Date.parse(serverNowIso) || Date.now();
        this.anchorPerfMs = performance.now();
        this.lastOffsetMs = this.anchorServerMs - Date.now();
        this.lastSyncedPerfMs = this.anchorPerfMs;
        this.confident = true;
    }

    sync(serverNowIso) {
        const parsed = Date.parse(serverNowIso);
        if (Number.isNaN(parsed)) {
            return;
        }
        const nowPerf = performance.now();
        this.lastOffsetMs = parsed - Date.now();
        this.anchorServerMs = parsed;
        this.anchorPerfMs = nowPerf;
        this.lastSyncedPerfMs = nowPerf;
        this.confident = Math.abs(this.lastOffsetMs) <= 5000 || true;
    }

    nowMs() {
        return this.anchorServerMs + (performance.now() - this.anchorPerfMs);
    }

    offsetMs() {
        return Math.round(this.lastOffsetMs);
    }

    isClockTrustworthy() {
        const hoursSinceSync = (performance.now() - this.lastSyncedPerfMs) / 3600000;
        return this.confident && hoursSinceSync < 72;
    }
}

export function formatCountdown(totalSeconds, forceHours = false) {
    const clamped = Math.max(0, Math.floor(totalSeconds));
    const hours = Math.floor(clamped / 3600);
    const minutes = Math.floor((clamped % 3600) / 60);
    const seconds = clamped % 60;

    const pad = (n) => String(n).padStart(2, '0');
    if (hours > 0 || forceHours) {
        return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
    }
    return `${pad(minutes)}:${pad(seconds)}`;
}

export function formatCountdownWords(totalSeconds, labels = {}) {
    const clamped = Math.max(0, Math.ceil(totalSeconds));
    const hoursLabel = labels.hours_short || 'jam';
    const minutesLabel = labels.minutes_short || 'menit';
    const suffix = labels.remaining_suffix || 'lagi';

    if (clamped < 600) {
        return {
            text: formatCountdown(clamped, false),
            urgent: true,
        };
    }

    const totalMinutes = Math.ceil(clamped / 60);
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    if (hours > 0 && minutes > 0) {
        return {
            text: `${hours} ${hoursLabel} ${minutes} ${minutesLabel} ${suffix}`,
            urgent: false,
        };
    }
    if (hours > 0) {
        return {
            text: `${hours} ${hoursLabel} ${suffix}`,
            urgent: false,
        };
    }

    return {
        text: `${minutes} ${minutesLabel} ${suffix}`,
        urgent: false,
    };
}

export function parseTimeMinutes(timeStr, fallbackMinutes = null) {
    if (typeof timeStr !== 'string') {
        return fallbackMinutes;
    }
    const match = timeStr.trim().match(/^(\d{1,2}):(\d{2})/);
    if (!match) {
        return fallbackMinutes;
    }
    const h = Number(match[1]);
    const m = Number(match[2]);
    if (Number.isNaN(h) || Number.isNaN(m) || h > 23 || m > 59) {
        return fallbackMinutes;
    }
    return h * 60 + m;
}

export function addMinutesToTimeString(timeStr, addMinutes) {
    const base = parseTimeMinutes(timeStr, null);
    const delta = Number(addMinutes);
    if (base === null || Number.isNaN(delta)) {
        return null;
    }
    const total = ((base + Math.round(delta)) % 1440 + 1440) % 1440;
    const h = Math.floor(total / 60);
    const m = total % 60;
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

export function getLocalMinutesOfDay(nowMs, timezone = 'Asia/Jakarta') {
    const dateObj = new Date(nowMs);
    try {
        const formatted = new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone || 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        }).format(dateObj);
        return parseTimeMinutes(formatted, dateObj.getHours() * 60 + dateObj.getMinutes());
    } catch {
        return dateObj.getHours() * 60 + dateObj.getMinutes();
    }
}

export function resolveTimeMode(snapshot, nowMs) {
    const explicitMode = snapshot?.display_settings?.time_mode;
    if (explicitMode === 'day') {
        return 'day';
    }
    if (explicitMode === 'night') {
        return 'night';
    }
    if (!explicitMode && snapshot?.display_settings?.auto_night_mode === false) {
        return 'day';
    }
    const tz = snapshot?.calendar?.timezone || 'Asia/Jakarta';
    const nowMin = getLocalMinutesOfDay(nowMs, tz);
    const syuruqMin = parseTimeMinutes(snapshot?.prayer_schedule?.times?.syuruq, 5 * 60 + 45);
    const maghribMin = parseTimeMinutes(snapshot?.prayer_schedule?.times?.maghrib, 18 * 60);

    return nowMin >= syuruqMin && nowMin < maghribMin ? 'day' : 'night';
}

export function resolveClientPrayerState(snapshot, nowMs) {
    const serverState = snapshot?.prayer_state ?? {};
    const schedule = snapshot?.prayer_schedule ?? {};
    const emergency = snapshot?.emergency_override ?? null;

    if (emergency && emergency.starts_at && emergency.ends_at) {
        const startMs = Date.parse(emergency.starts_at);
        const endMs = Date.parse(emergency.ends_at);
        if (nowMs >= startMs && nowMs < endMs) {
            return {
                mode: 'EMERGENCY',
                emergency,
                remainingSeconds: Math.ceil((endMs - nowMs) / 1000),
                nextPrayer: serverState.next_prayer ?? null,
                nextPrayerAtMs: serverState.next_prayer_at ? Date.parse(serverState.next_prayer_at) : null,
            };
        }
    }

    // Use server-authoritative active worship interval when current timestamp falls inside it
    if (serverState.state && serverState.state !== 'NORMAL' && serverState.state_started_at && serverState.state_ends_at) {
        const sStart = Date.parse(serverState.state_started_at);
        const sEnd = Date.parse(serverState.state_ends_at);
        if (nowMs >= sStart && nowMs < sEnd) {
            return {
                mode: serverState.state,
                activePrayer: serverState.active_prayer,
                stateEventKey: serverState.state_event_key,
                stateStartedAtMs: sStart,
                remainingSeconds: Math.ceil((sEnd - nowMs) / 1000),
                nextPrayer: serverState.next_prayer ?? null,
                nextPrayerAtMs: serverState.next_prayer_at ? Date.parse(serverState.next_prayer_at) : null,
            };
        }
    }

    // Offline / between-poll deterministic calculation from verified UTC obligatory timestamps
    const utcMap = schedule.utc_obligatory ?? {};
    const rules = schedule.rules ?? {};
    const adhanFallbackMin = Math.min(8, Math.max(2, Number(rules.adhan_fallback_minutes ?? 4)));

    let nextPrayer = serverState.next_prayer ?? null;
    let nextPrayerAtMs = serverState.next_prayer_at ? Date.parse(serverState.next_prayer_at) : null;

    const suppressDzuhurToday = Boolean(rules.suppress_dzuhur_today);

    for (const prayer of OBLIGATORY_ORDER) {
        if (prayer === 'dzuhur' && suppressDzuhurToday) {
            continue;
        }
        const iso = utcMap[prayer];
        if (!iso) continue;
        const prayerAt = Date.parse(iso);
        if (Number.isNaN(prayerAt)) continue;

        if (prayerAt > nowMs && (!nextPrayerAtMs || prayerAt < nextPrayerAtMs || nextPrayerAtMs <= nowMs)) {
            nextPrayer = prayer;
            nextPrayerAtMs = prayerAt;
        }

        const preMin = Number(rules.pre_adhan_minutes?.[prayer] ?? 10);
        const defaultIqamah = prayer === 'isya' ? 0 : 10;
        const iqamahMin = Math.max(0, Number(rules.iqamah_minutes?.[prayer] ?? defaultIqamah));
        const dimMin = Number(rules.dim_minutes?.[prayer] ?? 12);

        const preStart = prayerAt - preMin * 60000;
        const adhanEnd = prayerAt + adhanFallbackMin * 60000;
        const iqamahEnd = adhanEnd + iqamahMin * 60000;
        const dimEnd = iqamahEnd + dimMin * 60000;

        if (preMin > 0 && nowMs >= preStart && nowMs < prayerAt) {
            return {
                mode: 'PRE_ADHAN',
                activePrayer: prayer,
                stateEventKey: `${schedule.local_date}:${prayer}:PRE_ADHAN`,
                remainingSeconds: Math.ceil((prayerAt - nowMs) / 1000),
                nextPrayer: prayer,
                nextPrayerAtMs: prayerAt,
            };
        }

        if (nowMs >= prayerAt && nowMs < adhanEnd) {
            return {
                mode: 'ADHAN',
                activePrayer: prayer,
                stateEventKey: `${schedule.local_date}:${prayer}:ADHAN`,
                stateStartedAtMs: prayerAt,
                remainingSeconds: Math.ceil((adhanEnd - nowMs) / 1000),
                nextPrayer,
                nextPrayerAtMs,
            };
        }

        if (iqamahMin > 0 && nowMs >= adhanEnd && nowMs < iqamahEnd) {
            return {
                mode: 'IQAMAH',
                activePrayer: prayer,
                stateEventKey: `${schedule.local_date}:${prayer}:IQAMAH`,
                remainingSeconds: Math.ceil((iqamahEnd - nowMs) / 1000),
                nextPrayer,
                nextPrayerAtMs,
            };
        }

        if (nowMs >= iqamahEnd && nowMs < dimEnd) {
            return {
                mode: 'SALAH_DIM',
                activePrayer: prayer,
                stateEventKey: `${schedule.local_date}:${prayer}:SALAH_DIM`,
                remainingSeconds: Math.ceil((dimEnd - nowMs) / 1000),
                nextPrayer,
                nextPrayerAtMs,
            };
        }
    }

    return {
        mode: 'NORMAL',
        activePrayer: null,
        stateEventKey: null,
        remainingSeconds: 0,
        nextPrayer,
        nextPrayerAtMs,
    };
}

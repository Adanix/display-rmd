import Alpine from 'alpinejs';

window.Alpine = Alpine;

window.mdisNotify = ({ tone = 'info', title = '', message = '', duration = 4500 } = {}) => {
    window.dispatchEvent(new CustomEvent('mdis:toast', {
        detail: { tone, title, message, duration },
    }));
};

document.addEventListener('alpine:init', () => {
    Alpine.data('confirmModal', (initialOpen = false) => ({
        open: initialOpen,
        submitting: false,
        opener: null,
        show(event) {
            this.opener = event?.currentTarget ?? document.activeElement;
            this.open = true;
            this.$nextTick(() => {
                const focusTarget = this.$refs.dialog?.querySelector('[data-autofocus], button, input, textarea');
                if (focusTarget) {
                    focusTarget.focus();
                }
            });
        },
        close() {
            if (this.submitting) {
                return;
            }
            this.open = false;
            if (this.opener && typeof this.opener.focus === 'function') {
                this.opener.focus();
            }
        },
    }));

    Alpine.data('globalConfirmDialog', () => ({
        open: false,
        submitting: false,
        title: 'Konfirmasi Tindakan',
        message: '',
        confirmLabel: 'Ya, Lanjutkan',
        cancelLabel: 'Batal',
        tone: 'danger',
        pendingCallback: null,
        opener: null,
        init() {
            window.addEventListener('mdis:confirm', (event) => {
                const detail = event.detail || {};
                this.opener = detail.opener ?? document.activeElement;
                this.title = detail.title || 'Konfirmasi Tindakan';
                this.message = detail.message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
                this.confirmLabel = detail.confirmLabel || 'Ya, Lanjutkan';
                this.cancelLabel = detail.cancelLabel || 'Batal';
                this.tone = detail.tone || 'danger';
                this.pendingCallback = typeof detail.onConfirm === 'function' ? detail.onConfirm : null;
                this.submitting = false;
                this.open = true;
                this.$nextTick(() => {
                    this.$refs.cancelBtn?.focus();
                });
            });
        },
        confirm() {
            if (this.submitting) {
                return;
            }
            const cb = this.pendingCallback;
            this.submitting = true;
            this.open = false;
            this.pendingCallback = null;
            if (typeof cb === 'function') {
                cb();
            }
            this.submitting = false;
        },
        close() {
            if (this.submitting) {
                return;
            }
            this.open = false;
            this.pendingCallback = null;
            if (this.opener && typeof this.opener.focus === 'function') {
                this.opener.focus();
            }
        },
    }));

    Alpine.data('globalToast', () => ({
        items: [],
        init() {
            window.addEventListener('mdis:toast', (event) => {
                const d = event.detail || {};
                const id = `${Date.now()}-${Math.random().toString(16).slice(2)}`;
                this.items.push({
                    id,
                    tone: d.tone || 'info',
                    title: d.title || '',
                    message: d.message || '',
                });
                const duration = Number(d.duration ?? 4500);
                if (duration > 0) {
                    window.setTimeout(() => this.dismiss(id), duration);
                }
            });
        },
        dismiss(id) {
            this.items = this.items.filter((item) => item.id !== id);
        },
    }));

    Alpine.data('sidebarNav', (initialOpenGroups = []) => ({
        search: '',
        openGroups: {},
        init() {
            const defaults = {};
            for (const key of initialOpenGroups) {
                defaults[key] = true;
            }
            try {
                const saved = JSON.parse(window.localStorage.getItem('mdis_sidebar_groups') || 'null');
                if (saved && typeof saved === 'object') {
                    this.openGroups = { ...saved, ...defaults };
                } else {
                    this.openGroups = defaults;
                }
            } catch {
                this.openGroups = defaults;
            }
        },
        isOpen(key) {
            if (this.search.trim() !== '') {
                return true;
            }
            return Boolean(this.openGroups[key]);
        },
        toggle(key) {
            this.openGroups[key] = !this.openGroups[key];
            try {
                window.localStorage.setItem('mdis_sidebar_groups', JSON.stringify(this.openGroups));
            } catch {
                // Ignore storage quota errors
            }
        },
        matchesItem(label) {
            const q = this.search.trim().toLowerCase();
            if (q === '') {
                return true;
            }
            return String(label || '').toLowerCase().includes(q);
        },
        matchesGroup(labels) {
            const q = this.search.trim().toLowerCase();
            if (q === '') {
                return true;
            }
            return Array.isArray(labels) && labels.some((lbl) => String(lbl || '').toLowerCase().includes(q));
        },
    }));

    Alpine.data('displayPreviewController', (config = {}) => ({
        simMode: 'LIVE',
        simTheme: config.initialTheme || 'sky',
        simTimeMode: config.initialTimeMode || 'auto',
        slideIndex: 0,
        totalSlides: Number(config.totalSlides || 0),
        slideTitle: '',
        resolvedMode: 'NORMAL',
        autoPlay: true,
        frameReady: false,
        get simModeLabel() {
            const labels = {
                LIVE: `Aktual (${this.resolvedMode})`,
                NORMAL: 'Normal',
                PRE_ADHAN: 'Pra-Adzan',
                ADHAN: 'Adzan',
                IQAMAH: 'Iqamah',
                SALAH_DIM: 'Mode Redup Sholat',
                JUMUAH_KHUTBAH: 'Khutbah Jumat',
                EMERGENCY: 'Darurat (Simulasi)',
            };
            return labels[this.simMode] || this.simMode;
        },
        init() {
            window.addEventListener('message', (event) => {
                if (event.origin !== window.location.origin) {
                    return;
                }
                const data = event.data;
                if (!data || data.type !== 'mdis:preview_state') {
                    return;
                }
                this.frameReady = true;
                this.slideIndex = Number(data.slideIndex ?? 0);
                this.totalSlides = Number(data.totalSlides ?? this.totalSlides);
                this.slideTitle = String(data.slideTitle || '');
                this.resolvedMode = String(data.resolvedMode || 'NORMAL');
                this.autoPlay = Boolean(data.autoPlay ?? true);
            });
        },
        postToFrame(cmd, value = null) {
            const win = this.$refs.frame?.contentWindow;
            if (!win) {
                return;
            }
            win.postMessage({ type: 'mdis:preview_cmd', cmd, value }, window.location.origin);
        },
        onFrameLoad() {
            this.frameReady = true;
            this.postToFrame('setTheme', this.simTheme);
            this.postToFrame('setTimeMode', this.simTimeMode);
            this.postToFrame('setSimMode', this.simMode);
            this.postToFrame('setAutoPlay', this.autoPlay);
            this.postToFrame('requestState');
        },
        setSimMode(mode) {
            this.simMode = mode;
            this.postToFrame('setSimMode', mode);
        },
        setTheme(theme) {
            this.simTheme = theme;
            this.postToFrame('setTheme', theme);
        },
        setTimeMode(mode) {
            this.simTimeMode = mode;
            this.postToFrame('setTimeMode', mode);
        },
        prevSlide() {
            this.postToFrame('prevSlide');
        },
        nextSlide() {
            this.postToFrame('nextSlide');
        },
        goToSlide(idx) {
            this.slideIndex = idx;
            this.postToFrame('goToSlide', idx);
        },
        toggleAutoPlay() {
            this.autoPlay = !this.autoPlay;
            this.postToFrame('setAutoPlay', this.autoPlay);
        },
        toggleFullscreen() {
            const target = this.$refs.frameContainer || this.$refs.frame;
            if (!target) {
                return;
            }
            if (document.fullscreenElement) {
                document.exitFullscreen?.();
            } else {
                target.requestFullscreen?.();
            }
        },
    }));

    Alpine.data('idrCurrencyInput', (options = {}) => ({
        allowNegative: Boolean(options.allowNegative),
        formatValue(raw) {
            const text = String(raw || '').trim();
            const isNegative = this.allowNegative && text.startsWith('-');
            const stripped = text.replace(/^-?(?:Rp\.?|IDR)?\s*/i, '');

            let wholePart = stripped;
            let fracPart = '';
            let hasComma = false;

            if (stripped.includes(',')) {
                const idx = stripped.lastIndexOf(',');
                wholePart = stripped.slice(0, idx);
                fracPart = stripped.slice(idx + 1).replace(/\D/g, '').slice(0, 2);
                hasComma = true;
            } else if (/^\d+\.\d{1,2}$/.test(stripped)) {
                const [w, f] = stripped.split('.');
                wholePart = w;
                if (f !== '00') {
                    fracPart = f;
                    hasComma = true;
                }
            }

            const digits = wholePart.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
            if (digits === '' && !hasComma) {
                return isNegative ? '-' : '';
            }
            const prefix = isNegative ? '-Rp. ' : 'Rp. ';
            const formattedWhole = (digits || '0').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return hasComma ? `${prefix}${formattedWhole},${fracPart}` : `${prefix}${formattedWhole}`;
        },
        prefixLen(value) {
            if (value.startsWith('-Rp. ')) {
                return 5;
            }
            if (value.startsWith('Rp. ')) {
                return 4;
            }
            return value.startsWith('-') ? 1 : 0;
        },
        init() {
            const raw = String(this.$el.value || '').trim();
            if (raw === '') {
                return;
            }
            this.$el.value = this.formatValue(raw);
        },
        onKeydown(event) {
            const el = this.$el;
            const start = el.selectionStart ?? 0;
            const end = el.selectionEnd ?? 0;
            const minPrefix = this.prefixLen(el.value);

            if (event.key === 'Backspace' && start === end) {
                if (el.value.startsWith('-Rp. ') && start <= 5) {
                    event.preventDefault();
                    const rest = el.value.slice(5);
                    if (rest.length <= 1) {
                        el.value = '';
                        el.setSelectionRange(0, 0);
                    } else {
                        el.value = this.formatValue(rest);
                        el.setSelectionRange(this.prefixLen(el.value), this.prefixLen(el.value));
                    }
                    return;
                }
                if (start <= 4 && el.value.startsWith('Rp. ')) {
                    event.preventDefault();
                    return;
                }
                if (start > minPrefix && el.value[start - 1] === '.') {
                    event.preventDefault();
                    const before = el.value.slice(0, start - 2);
                    const after = el.value.slice(start);
                    const digitsBefore = (before.match(/\d/g) || []).length;
                    el.value = this.formatValue(before + after);
                    this.restoreCaret(el, digitsBefore);
                }
            } else if (event.key === 'Delete' && start === end && start >= minPrefix && el.value[start] === '.') {
                event.preventDefault();
                const before = el.value.slice(0, start);
                const after = el.value.slice(start + 2);
                const digitsBefore = (before.match(/\d/g) || []).length;
                el.value = this.formatValue(before + after);
                this.restoreCaret(el, digitsBefore);
            }
        },
        onInput() {
            const el = this.$el;
            const caret = el.selectionStart ?? el.value.length;
            const beforeCaret = el.value.slice(0, caret);
            const digitsBeforeCaret = (beforeCaret.match(/\d/g) || []).length;
            const wasAtEnd = caret >= el.value.length;
            el.value = this.formatValue(el.value);
            if (wasAtEnd && el.value.includes(',')) {
                el.setSelectionRange(el.value.length, el.value.length);
                return;
            }
            this.restoreCaret(el, digitsBeforeCaret);
        },
        restoreCaret(el, digitCount) {
            if (el.value === '') {
                el.setSelectionRange(0, 0);
                return;
            }
            if (el.value === '-') {
                el.setSelectionRange(1, 1);
                return;
            }
            let seen = 0;
            let targetPos = this.prefixLen(el.value);
            for (let i = 0; i < el.value.length; i += 1) {
                if (/\d/.test(el.value[i])) {
                    seen += 1;
                    if (seen === digitCount) {
                        targetPos = i + 1;
                        break;
                    }
                }
            }
            if (digitCount > seen) {
                targetPos = el.value.length;
            }
            el.setSelectionRange(targetPos, targetPos);
        },
    }));

    Alpine.data('idleGuard', (idleMinutes = 0, pingUrl = '') => ({
        warningVisible: false,
        remainingSeconds: 120,
        lastActivity: Date.now(),
        lastServerPing: Date.now(),
        timer: null,
        init() {
            if (Number(idleMinutes) <= 0) {
                return;
            }
            const pingIntervalMs = Math.min(300000, Math.max(60000, Math.floor((idleMinutes * 60 * 1000) / 3)));
            const reset = () => {
                const now = Date.now();
                this.lastActivity = now;
                if (this.warningVisible) {
                    this.warningVisible = false;
                }
                if (pingUrl && (now - this.lastServerPing) >= pingIntervalMs) {
                    this.lastServerPing = now;
                    fetch(pingUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => {});
                }
            };
            ['click', 'keydown', 'input', 'touchstart'].forEach((evt) => {
                window.addEventListener(evt, reset, { passive: true });
            });
            const warnAfterMs = Math.max(60000, (idleMinutes - 2) * 60 * 1000);
            this.timer = window.setInterval(() => {
                const elapsed = Date.now() - this.lastActivity;
                if (elapsed >= warnAfterMs) {
                    this.warningVisible = true;
                    const leftMs = Math.max(0, idleMinutes * 60 * 1000 - elapsed);
                    this.remainingSeconds = Math.ceil(leftMs / 1000);
                    if (leftMs <= 0) {
                        window.clearInterval(this.timer);
                        window.location.href = '/login';
                    }
                }
            }, 5000);
        },
        async extendSession() {
            if (pingUrl) {
                try {
                    const res = await fetch(pingUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (res.status === 401 || res.redirected) {
                        window.location.href = '/login';
                        return;
                    }
                } catch {
                    // Network error handled by standard navigation
                }
            }
            this.lastActivity = Date.now();
            this.lastServerPing = Date.now();
            this.warningVisible = false;
        },
    }));
});

// Intercept declarative form confirmation before disabling submit buttons (replaces window.confirm)
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const message = form.dataset.confirmMessage;
    if (!message || form.dataset.confirmed === 'true') {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    const submitter = event.submitter instanceof HTMLElement ? event.submitter : document.activeElement;
    window.dispatchEvent(new CustomEvent('mdis:confirm', {
        detail: {
            title: form.dataset.confirmTitle || 'Konfirmasi Tindakan',
            message,
            confirmLabel: form.dataset.confirmButton || 'Ya, Lanjutkan',
            cancelLabel: form.dataset.confirmCancel || 'Batal',
            tone: form.dataset.confirmTone || 'danger',
            opener: submitter,
            onConfirm: () => {
                form.dataset.confirmed = 'true';
                if (typeof form.requestSubmit === 'function') {
                    if (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) {
                        form.requestSubmit(submitter);
                    } else {
                        form.requestSubmit();
                    }
                } else {
                    form.submit();
                }
            },
        },
    }));
}, true);

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.dataset.allowRepeat === 'true') {
        return;
    }
    const buttons = new Set(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
    if (form.id) {
        document.querySelectorAll(`button[type="submit"][form="${CSS.escape(form.id)}"], input[type="submit"][form="${CSS.escape(form.id)}"]`).forEach((b) => buttons.add(b));
    }
    buttons.forEach((btn) => {
        if (btn.disabled) {
            return;
        }
        btn.dataset.originalText = btn.textContent ?? '';
        btn.setAttribute('aria-busy', 'true');
        btn.disabled = true;
    });
});

Alpine.start();

// Broadcast instant display refresh to any open TV Display tab in the same browser
const publishedMeta = document.querySelector('meta[name="mdis-published-version"]');
if (publishedMeta && publishedMeta.content && typeof BroadcastChannel !== 'undefined') {
    const channel = new BroadcastChannel('mdis_display_updates');
    channel.postMessage({
        type: 'snapshot_published',
        version: publishedMeta.content,
        at: Date.now(),
    });
    channel.close();
}

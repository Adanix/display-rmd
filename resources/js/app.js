import Alpine from 'alpinejs';

window.Alpine = Alpine;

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

    Alpine.data('idleGuard', (idleMinutes = 30, pingUrl = '') => ({
        warningVisible: false,
        remainingSeconds: 120,
        lastActivity: Date.now(),
        timer: null,
        init() {
            const reset = () => {
                this.lastActivity = Date.now();
                if (this.warningVisible) {
                    this.warningVisible = false;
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
                }
            }, 5000);
        },
        async extendSession() {
            if (pingUrl) {
                try {
                    await fetch(pingUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                } catch {
                    // Network error handled by standard navigation
                }
            }
            this.lastActivity = Date.now();
            this.warningVisible = false;
        },
    }));
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.dataset.allowRepeat === 'true') {
        return;
    }
    const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
    submitButtons.forEach((btn) => {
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

<div
    x-data="globalConfirmDialog()"
    x-show="open"
    x-cloak
    @keydown.escape.window="close()"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/55 backdrop-blur-[2px]"
    x-transition:enter="transition ease-out duration-150"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-100"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="globalConfirmTitle"
    aria-describedby="globalConfirmMessage"
>
    <div
        @click.outside="close()"
        class="w-full max-w-md bg-[var(--color-surface-elevated)] border border-[var(--color-border-strong)] rounded-[var(--radius-lg)] shadow-2xl overflow-hidden"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-95 translate-y-1"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-1"
    >
        <div class="p-5 flex items-start gap-4">
            <span
                class="w-11 h-11 rounded-full flex items-center justify-center shrink-0"
                :class="{
                    'bg-[var(--color-danger-bg)] text-[var(--color-danger-fg)]': tone === 'danger',
                    'bg-[var(--color-warning-bg)] text-[var(--color-warning-fg)]': tone === 'warning',
                    'bg-[var(--color-info-bg)] text-[var(--color-info-fg)]': tone !== 'danger' && tone !== 'warning',
                }"
            >
                <x-ui.icon name="alert" class="w-6 h-6" />
            </span>

            <div class="min-w-0 flex-1 space-y-1.5">
                <h2 id="globalConfirmTitle" class="text-lg font-bold text-[var(--color-ink-primary)]" x-text="title"></h2>
                <p id="globalConfirmMessage" class="text-[15px] leading-relaxed text-[var(--color-ink-secondary)]" x-text="message"></p>
            </div>
        </div>

        <div class="px-5 py-3.5 bg-[var(--color-canvas)] border-t border-[var(--color-border-subtle)] flex flex-wrap items-center justify-end gap-2.5">
            <button
                type="button"
                x-ref="cancelBtn"
                @click="close()"
                class="min-h-11 px-4 py-2 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)] cursor-pointer transition-colors"
                x-text="cancelLabel"
            ></button>

            <button
                type="button"
                @click="confirm()"
                :disabled="submitting"
                class="min-h-11 px-4 py-2 text-sm font-bold rounded-[var(--radius-md)] border cursor-pointer transition-colors disabled:opacity-50"
                :class="{
                    'bg-[var(--color-danger-fg)] text-white border-[var(--color-danger-fg)] hover:opacity-90': tone === 'danger',
                    'bg-[var(--color-warning-fg)] text-white border-[var(--color-warning-fg)] hover:opacity-90': tone === 'warning',
                    'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] border-[var(--color-brand-primary)] hover:bg-[var(--color-brand-hover)]': tone !== 'danger' && tone !== 'warning',
                }"
                x-text="confirmLabel"
            ></button>
        </div>
    </div>
</div>

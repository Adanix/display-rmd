<div
    x-data="globalToast()"
    class="fixed bottom-4 right-4 z-50 flex flex-col gap-2.5 w-[min(calc(100vw-2rem),24rem)] pointer-events-none"
    aria-live="polite"
    aria-atomic="true"
>
    <template x-for="item in items" :key="item.id">
        <div
            class="pointer-events-auto rounded-[var(--radius-md)] border px-4 py-3 shadow-lg flex items-start justify-between gap-3"
            :class="{
                'bg-[var(--color-success-bg)] text-[var(--color-success-fg)] border-[var(--color-success-fg)]/35': item.tone === 'success',
                'bg-[var(--color-warning-bg)] text-[var(--color-warning-fg)] border-[var(--color-warning-fg)]/35': item.tone === 'warning',
                'bg-[var(--color-danger-bg)] text-[var(--color-danger-fg)] border-[var(--color-danger-fg)]/35': item.tone === 'danger' || item.tone === 'error',
                'bg-[var(--color-info-bg)] text-[var(--color-info-fg)] border-[var(--color-info-fg)]/35': !['success', 'warning', 'danger', 'error'].includes(item.tone),
            }"
            role="status"
        >
            <div class="min-w-0 flex-1 space-y-0.5">
                <p x-show="item.title" class="font-bold text-sm" x-text="item.title"></p>
                <p class="text-sm leading-snug" x-text="item.message"></p>
            </div>
            <button
                type="button"
                @click="dismiss(item.id)"
                class="min-w-8 min-h-8 inline-flex items-center justify-center rounded hover:bg-black/5 shrink-0 cursor-pointer"
                aria-label="Tutup notifikasi"
            >
                <x-ui.icon name="x" class="w-4 h-4" />
            </button>
        </div>
    </template>
</div>

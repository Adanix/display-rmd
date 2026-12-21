@props([
    'name',
    'title',
    'closeable' => true,
])

<div
    x-show="open"
    x-cloak
    @keydown.escape.window="{{ $closeable ? 'close()' : '' }}"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50"
    role="dialog"
    aria-modal="true"
    aria-labelledby="modal_{{ $name }}_title"
>
    <div
        x-ref="dialog"
        @click.outside="{{ $closeable ? 'close()' : '' }}"
        class="admin-dialog w-full bg-[var(--color-surface-elevated)] border border-[var(--color-border-strong)] rounded-[var(--radius-lg)] shadow-xl flex flex-col overflow-hidden"
    >
        <div class="flex items-center justify-between gap-4 px-5 py-4 border-b border-[var(--color-border-subtle)]">
            <h2 id="modal_{{ $name }}_title" class="text-lg font-bold text-[var(--color-ink-primary)]">{{ $title }}</h2>
            @if ($closeable)
                <button type="button" @click="close()" class="min-w-11 min-h-11 inline-flex items-center justify-center rounded-[var(--radius-md)] hover:bg-[var(--color-surface-subtle)]" aria-label="Tutup dialog">
                    <x-ui.icon name="x" class="w-5 h-5" />
                </button>
            @endif
        </div>

        <div class="p-5 overflow-y-auto flex-1 space-y-4">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="px-5 py-4 border-t border-[var(--color-border-subtle)] bg-[var(--color-canvas)] flex flex-wrap items-center justify-end gap-3">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>

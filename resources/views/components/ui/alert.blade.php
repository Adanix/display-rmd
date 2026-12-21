@props([
    'tone' => 'info',
    'title' => null,
    'dismissible' => false,
])

@php
    $styles = match ($tone) {
        'success' => 'bg-[var(--color-success-bg)] text-[var(--color-success-fg)] border-[var(--color-success-fg)]/35',
        'warning' => 'bg-[var(--color-warning-bg)] text-[var(--color-warning-fg)] border-[var(--color-warning-fg)]/35',
        'danger', 'error' => 'bg-[var(--color-danger-bg)] text-[var(--color-danger-fg)] border-[var(--color-danger-fg)]/35',
        default => 'bg-[var(--color-info-bg)] text-[var(--color-info-fg)] border-[var(--color-info-fg)]/35',
    };
@endphp

<div
    x-data="{ visible: true }"
    x-show="visible"
    role="{{ in_array($tone, ['danger', 'error', 'warning'], true) ? 'alert' : 'status' }}"
    {{ $attributes->merge(['class' => "rounded-[var(--radius-md)] border px-4 py-3.5 flex items-start justify-between gap-3 {$styles}"]) }}
>
    <div class="min-w-0 flex-1 space-y-1">
        @if ($title)
            <p class="font-bold text-base">{{ $title }}</p>
        @endif
        <div class="text-[15px] leading-relaxed">{{ $slot }}</div>
    </div>

    @if ($dismissible)
        <button type="button" @click="visible = false" class="min-w-11 min-h-11 inline-flex items-center justify-center rounded-[var(--radius-sm)] hover:bg-black/5 shrink-0" aria-label="Tutup pemberitahuan">
            <x-ui.icon name="x" class="w-5 h-5" />
        </button>
    @endif
</div>

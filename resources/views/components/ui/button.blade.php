@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'disabled' => false,
    'icon' => null,
])

@php
    $base = 'inline-flex items-center justify-center gap-2 font-bold rounded-[var(--radius-md)] transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-3 focus-visible:outline-[var(--color-focus-ring)] focus-visible:outline-offset-2';

    $sizes = match ($size) {
        'sm' => 'min-h-11 px-4 py-2 text-sm',
        'lg' => 'min-h-13 px-6 py-3 text-base',
        default => 'min-h-12 px-5 py-2.5 text-base',
    };

    $variants = match ($variant) {
        'secondary' => 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border border-[var(--color-border-strong)] hover:bg-[var(--color-surface-subtle)]',
        'danger' => 'bg-[var(--color-danger-fg)] text-white border border-[var(--color-danger-fg)] hover:opacity-90',
        'ghost' => 'bg-transparent text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]',
        'subtle' => 'bg-[var(--color-surface-subtle)] text-[var(--color-ink-primary)] border border-[var(--color-border-subtle)] hover:border-[var(--color-border-strong)]',
        default => 'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] border border-[var(--color-brand-primary)] hover:bg-[var(--color-brand-hover)]',
    };

    $classes = "{$base} {$sizes} {$variants}";
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="w-5 h-5 shrink-0" />
        @endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button type="{{ $type }}" @disabled($disabled) {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="w-5 h-5 shrink-0" />
        @endif
        <span>{{ $slot }}</span>
    </button>
@endif

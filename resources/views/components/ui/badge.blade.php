@props([
    'status' => 'neutral',
    'label' => null,
])

@php
    $normalized = strtolower((string) $status);
    $tone = match ($normalized) {
        'published', 'posted', 'approved', 'verified', 'online', 'healthy', 'received', 'active', 'visible', 'success' => 'bg-[var(--color-success-bg)] text-[var(--color-success-fg)] border-[var(--color-success-fg)]/25',
        'scheduled', 'pending', 'pending_approval', 'pending_verification', 'degraded', 'warning', 'stale', 'confirmed', 'urgent', 'manual_override', 'hidden', 'category_disabled' => 'bg-[var(--color-warning-bg)] text-[var(--color-warning-fg)] border-[var(--color-warning-fg)]/30',
        'failed', 'offline', 'revoked', 'cancelled', 'rejected', 'critical', 'danger', 'reversed' => 'bg-[var(--color-danger-bg)] text-[var(--color-danger-fg)] border-[var(--color-danger-fg)]/25',
        'info', 'pledged' => 'bg-[var(--color-info-bg)] text-[var(--color-info-fg)] border-[var(--color-info-fg)]/25',
        default => 'bg-[var(--color-neutral-bg)] text-[var(--color-neutral-fg)] border-[var(--color-border-subtle)]',
    };

    $text = $label ?? (__('masjid.status.'.$normalized) !== 'masjid.status.'.$normalized ? __('masjid.status.'.$normalized) : ucfirst(str_replace('_', ' ', $normalized)));
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 px-2.5 py-1 text-sm font-bold rounded-full border whitespace-nowrap {$tone}"]) }}>
    <span class="w-2 h-2 rounded-full bg-current shrink-0" aria-hidden="true"></span>
    <span>{{ $text }}</span>
</span>

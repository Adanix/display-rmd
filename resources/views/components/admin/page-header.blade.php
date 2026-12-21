@props([
    'title',
    'description' => null,
])

<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-4 border-b border-[var(--color-border-subtle)]">
    <div class="min-w-0 space-y-1">
        <h1>{{ $title }}</h1>
        @if ($description)
            <p class="text-base text-[var(--color-ink-secondary)] max-w-3xl">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-3 shrink-0">
            {{ $actions }}
        </div>
    @endisset
</div>

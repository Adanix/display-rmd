@props([
    'title',
    'description' => null,
])

<section {{ $attributes->merge(['class' => 'admin-card space-y-5']) }}>
    <div class="space-y-1 pb-3 border-b border-[var(--color-border-subtle)]">
        <h2>{{ $title }}</h2>
        @if ($description)
            <p class="text-[15px] text-[var(--color-ink-secondary)]">{{ $description }}</p>
        @endif
    </div>

    <div class="space-y-4">
        {{ $slot }}
    </div>
</section>

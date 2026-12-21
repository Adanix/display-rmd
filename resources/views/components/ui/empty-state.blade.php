@props([
    'title',
    'description' => '',
])

<div {{ $attributes->merge(['class' => 'admin-card text-center py-10 px-6 flex flex-col items-center justify-center gap-3']) }}>
    <h3 class="text-lg font-bold text-[var(--color-ink-primary)]">{{ $title }}</h3>
    @if ($description !== '')
        <p class="text-base text-[var(--color-ink-secondary)] max-w-xl">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="pt-2">{{ $action }}</div>
    @endisset
</div>

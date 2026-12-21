@props([
    'caption',
    'isEmpty' => false,
    'emptyTitle' => 'Belum ada data',
    'emptyDescription' => 'Data yang Anda buat akan muncul di sini.',
])

@if ($isEmpty)
    <x-ui.empty-state :title="$emptyTitle" :description="$emptyDescription">
        @isset($emptyAction)
            <x-slot:action>{{ $emptyAction }}</x-slot:action>
        @endisset
    </x-ui.empty-state>
@else
    <div class="space-y-4">
        {{-- Desktop / Tablet wide table --}}
        <div class="hidden md:block bg-[var(--color-surface)] border border-[var(--color-border-subtle)] rounded-[var(--radius-lg)] overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <caption class="sr-only">{{ $caption }}</caption>
                <thead class="bg-[var(--color-surface-subtle)] border-b border-[var(--color-border-subtle)] text-[14px] font-bold text-[var(--color-ink-primary)]">
                    {{ $head }}
                </thead>
                <tbody class="divide-y divide-[var(--color-border-subtle)] text-[15px] text-[var(--color-ink-primary)]">
                    {{ $rows }}
                </tbody>
            </table>
        </div>

        {{-- Mobile stacked definition cards (zero horizontal overflow on VP-01..VP-06) --}}
        <div class="md:hidden space-y-3">
            {{ $mobile }}
        </div>

        @isset($pagination)
            <div class="pt-2">
                {{ $pagination }}
            </div>
        @endisset
    </div>
@endif

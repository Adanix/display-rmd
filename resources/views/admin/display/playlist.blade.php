@extends('layouts.admin')

@section('title', __('masjid.nav.playlist'))

@section('content')
    @php
        $summary = $catalog['summary'];
        $types = $catalog['types'];
        $slides = $catalog['slides'];
        $totalSlides = count($slides);
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.playlist')"
        description="Atur slide mana yang tampil di layar TV dan mana yang disembunyikan — berlaku untuk seluruh jenis slide aktif (jadwal Jumat, saldo & ringkasan keuangan, kultum, PHBI, galeri poster 16:9, Ramadhan, dan booking serambi)."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
            <form method="POST" action="{{ route('admin.display.publish') }}">
                @csrf
                <x-ui.button type="submit" icon="refresh">{{ __('masjid.actions.publish') }}</x-ui.button>
            </form>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Summary Strip + Bulk Actions --}}
    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
        <div class="md:col-span-7 grid grid-cols-3 gap-3">
            <div class="admin-card py-4 px-4">
                <p class="text-sm font-bold text-[var(--color-ink-muted)]">Total Slide</p>
                <p class="kpi-number text-[var(--color-ink-primary)] tabular-nums">{{ $summary['total'] }}</p>
            </div>
            <div class="admin-card py-4 px-4 border-[var(--color-success-fg)]/30 bg-[var(--color-success-bg)]/40">
                <p class="text-sm font-bold text-[var(--color-success-fg)]">Aktif di TV</p>
                <p class="kpi-number text-[var(--color-success-fg)] tabular-nums">{{ $summary['active'] }}</p>
            </div>
            <div class="admin-card py-4 px-4 border-[var(--color-warning-fg)]/30 bg-[var(--color-warning-bg)]/40">
                <p class="text-sm font-bold text-[var(--color-warning-fg)]">Disembunyikan</p>
                <p class="kpi-number text-[var(--color-warning-fg)] tabular-nums">{{ $summary['hidden'] }}</p>
            </div>
        </div>

        <div class="md:col-span-5 admin-card flex flex-col justify-center gap-3">
            <p class="text-sm font-bold text-[var(--color-ink-secondary)]">Aksi Cepat Seluruh Slide</p>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.display.playlist.bulk-visibility') }}">
                    @csrf
                    <input type="hidden" name="action" value="enable_all">
                    <x-ui.button type="submit" size="sm" icon="check">{{ __('masjid.actions.show_all') }}</x-ui.button>
                </form>
                <form
                    method="POST"
                    action="{{ route('admin.display.playlist.bulk-visibility') }}"
                    data-confirm-title="Sembunyikan Semua Slide?"
                    data-confirm-message="Sembunyikan semua slide dari layar TV? Layar hanya akan menampilkan identitas masjid dan jadwal sholat."
                    data-confirm-button="Ya, Sembunyikan Semua"
                    data-confirm-tone="warning"
                >
                    @csrf
                    <input type="hidden" name="action" value="disable_all">
                    <x-ui.button type="submit" size="sm" variant="secondary">{{ __('masjid.actions.hide_all') }}</x-ui.button>
                </form>
            </div>
        </div>
    </div>

    {{-- Section 1: Category / Slide Type Toggles (All 11 Types) --}}
    <x-admin.form-section
        title="Pengaturan per Jenis Slide"
        description="Matikan satu jenis slide jika ingin menyembunyikan seluruh slide di kategori tersebut sekaligus. Pengaturan ini tidak menghapus data konten."
    >
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach ($types as $t)
                <div @class([
                    'p-4 rounded-[var(--radius-md)] border flex flex-col justify-between gap-3 transition-colors',
                    'bg-[var(--color-surface)] border-[var(--color-border-subtle)]' => $t['enabled'],
                    'bg-[var(--color-neutral-bg)]/60 border-[var(--color-border-strong)] opacity-85' => ! $t['enabled'],
                ])>
                    <div class="space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-bold text-[15px] text-[var(--color-ink-primary)]">{{ $t['label'] }}</p>
                            <x-ui.badge :status="$t['enabled'] ? 'active' : 'inactive'" :label="$t['enabled'] ? 'Aktif' : 'Nonaktif'" />
                        </div>
                        <p class="text-xs text-[var(--color-ink-muted)] leading-relaxed">{{ $t['description'] }}</p>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                        <span class="text-xs font-bold text-[var(--color-ink-secondary)] tabular-nums">
                            {{ $t['active_count'] }} aktif / {{ $t['total_count'] }} tersedia
                        </span>

                        <form method="POST" action="{{ route('admin.display.playlist.types.update') }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="single_type" value="{{ $t['type'] }}">
                            <input type="hidden" name="enabled" value="{{ $t['enabled'] ? '0' : '1' }}">
                            <x-ui.button type="submit" size="sm" :variant="$t['enabled'] ? 'secondary' : 'primary'">
                                {{ $t['enabled'] ? 'Nonaktifkan' : 'Aktifkan' }}
                            </x-ui.button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </x-admin.form-section>

    {{-- Section 2: Unified Individual Slide Control --}}
    <section
        class="space-y-4"
        x-data="{
            filterStatus: 'all',
            filterType: 'all',
            searchQuery: '',
            matches(status, type, text) {
                if (this.filterStatus === 'active' && status !== 'active') return false;
                if (this.filterStatus === 'hidden' && status === 'active') return false;
                if (this.filterType !== 'all' && type !== this.filterType) return false;
                if (this.searchQuery.trim() !== '' && !text.toLowerCase().includes(this.searchQuery.trim().toLowerCase())) return false;
                return true;
            }
        }"
    >
        <div class="admin-card space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                    <h2>Daftar Semua Slide Layar TV</h2>
                    <p class="text-sm text-[var(--color-ink-secondary)]">
                        Klik <strong>Sembunyikan</strong> atau <strong>Tampilkan</strong> pada slide mana pun untuk langsung mengubah tayangan di TV. Gunakan panah untuk mengatur urutan.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        @click="filterStatus = 'all'"
                        :class="filterStatus === 'all' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                        class="min-h-10 px-3.5 text-sm font-bold rounded-[var(--radius-md)] border"
                    >Semua ({{ $summary['total'] }})</button>
                    <button
                        type="button"
                        @click="filterStatus = 'active'"
                        :class="filterStatus === 'active' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                        class="min-h-10 px-3.5 text-sm font-bold rounded-[var(--radius-md)] border"
                    >Aktif di TV ({{ $summary['active'] }})</button>
                    <button
                        type="button"
                        @click="filterStatus = 'hidden'"
                        :class="filterStatus === 'hidden' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                        class="min-h-10 px-3.5 text-sm font-bold rounded-[var(--radius-md)] border"
                    >Disembunyikan ({{ $summary['hidden'] }})</button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label for="slideSearchInput" class="text-sm font-bold">Cari Judul atau Keterangan</label>
                    <input
                        id="slideSearchInput"
                        type="search"
                        x-model="searchQuery"
                        placeholder="Ketik judul slide..."
                        class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                    >
                </div>
                <div class="flex flex-col gap-1">
                    <label for="slideTypeFilter" class="text-sm font-bold">Saring Jenis Slide</label>
                    <select
                        id="slideTypeFilter"
                        x-model="filterType"
                        class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                    >
                        <option value="all">Semua jenis slide</option>
                        @foreach ($types as $t)
                            <option value="{{ $t['type'] }}">{{ $t['label'] }} ({{ $t['total_count'] }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        @if ($totalSlides === 0)
            <x-ui.empty-state
                title="Belum ada slide yang siap tayang"
                description="Publikasikan jadwal Jumat, laporan keuangan, jadwal kultum, hitung mundur PHBI, poster galeri, program Ramadhan, atau booking serambi terlebih dahulu."
            />
        @else
            {{-- Desktop Table --}}
            <div class="hidden md:block bg-[var(--color-surface)] border border-[var(--color-border-subtle)] rounded-[var(--radius-lg)] overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <caption class="sr-only">Daftar seluruh slide layar TV</caption>
                    <thead class="bg-[var(--color-surface-subtle)] border-b border-[var(--color-border-subtle)] text-[14px] font-bold text-[var(--color-ink-primary)]">
                        <tr>
                            <th class="px-4 py-3">Urutan</th>
                            <th class="px-4 py-3">Slide & Jenis</th>
                            <th class="px-4 py-3">Status di TV</th>
                            <th class="px-4 py-3">Durasi (Detik)</th>
                            <th class="px-4 py-3">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--color-border-subtle)] text-[15px]">
                        @foreach ($slides as $idx => $slide)
                            @php
                                $statusKey = $slide['is_active_on_tv'] ? 'active' : (! $slide['type_enabled'] ? 'category_disabled' : 'hidden');
                                $searchText = $slide['title'].' '.$slide['subtitle'].' '.$slide['type_label'];
                            @endphp
                            <tr
                                x-show="matches('{{ $slide['is_active_on_tv'] ? 'active' : 'hidden' }}', '{{ $slide['type'] }}', @js($searchText))"
                                @class(['bg-[var(--color-neutral-bg)]/40' => ! $slide['is_active_on_tv']])
                            >
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-bold tabular-nums w-8">#{{ $slide['position'] }}</span>
                                        <form method="POST" action="{{ route('admin.display.playlist.reorder') }}">
                                            @csrf
                                            <input type="hidden" name="slide_key" value="{{ $slide['slide_key'] }}">
                                            <input type="hidden" name="direction" value="up">
                                            <button type="submit" @disabled($idx === 0) title="Geser naik" class="min-w-9 min-h-9 rounded border border-[var(--color-border-strong)] bg-[var(--color-surface)] disabled:opacity-35 hover:bg-[var(--color-surface-subtle)] font-bold">↑</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.display.playlist.reorder') }}">
                                            @csrf
                                            <input type="hidden" name="slide_key" value="{{ $slide['slide_key'] }}">
                                            <input type="hidden" name="direction" value="down">
                                            <button type="submit" @disabled($idx === $totalSlides - 1) title="Geser turun" class="min-w-9 min-h-9 rounded border border-[var(--color-border-strong)] bg-[var(--color-surface)] disabled:opacity-35 hover:bg-[var(--color-surface-subtle)] font-bold">↓</button>
                                        </form>
                                    </div>
                                </td>

                                <td class="px-4 py-3 min-w-[16rem]">
                                    <div class="flex flex-wrap items-center gap-2 mb-1">
                                        <x-ui.badge status="info" :label="$slide['type_label']" />
                                        @if (($slide['severity'] ?? null) === 'urgent')
                                            <x-ui.badge status="urgent" />
                                        @endif
                                    </div>
                                    <p class="font-bold text-[var(--color-ink-primary)]">{{ $slide['title'] }}</p>
                                    @if ($slide['subtitle'] !== '')
                                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $slide['subtitle'] }}</p>
                                    @endif
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if ($slide['is_active_on_tv'])
                                        <x-ui.badge status="visible" />
                                    @elseif (! $slide['type_enabled'])
                                        <x-ui.badge status="category_disabled" />
                                    @else
                                        <x-ui.badge status="hidden" />
                                    @endif
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <form method="POST" action="{{ route('admin.display.playlist.duration.update') }}" class="inline-flex items-center gap-2">
                                        @csrf
                                        <input type="hidden" name="slide_key" value="{{ $slide['slide_key'] }}">
                                        <input type="hidden" name="label" value="{{ $slide['title'] }}">
                                        <input
                                            type="number"
                                            name="duration_seconds"
                                            value="{{ $slide['duration_seconds'] }}"
                                            min="15"
                                            max="90"
                                            aria-label="Durasi tayang {{ $slide['title'] }}"
                                            class="w-20 min-h-10 px-2 border border-[var(--color-border-strong)] rounded bg-[var(--color-surface)] tabular-nums"
                                        >
                                        <x-ui.button type="submit" size="sm" variant="secondary">Simpan</x-ui.button>
                                    </form>
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('admin.display.playlist.toggle-slide') }}">
                                            @csrf
                                            <input type="hidden" name="slide_key" value="{{ $slide['slide_key'] }}">
                                            <input type="hidden" name="visible" value="{{ $slide['slide_enabled'] ? '0' : '1' }}">
                                            <x-ui.button type="submit" size="sm" :variant="$slide['slide_enabled'] ? 'danger' : 'primary'">
                                                {{ $slide['slide_enabled'] ? __('masjid.actions.hide') : __('masjid.actions.show') }}
                                            </x-ui.button>
                                        </form>

                                        @if ($slide['edit_url'])
                                            <x-ui.button size="sm" variant="subtle" :href="$slide['edit_url']">{{ __('masjid.actions.edit') }}</x-ui.button>
                                        @endif

                                        @if ($slide['has_custom_entry'] && $slide['entry_id'])
                                            <form method="POST" action="{{ route('admin.display.playlist.destroy', $slide['entry_id']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <x-ui.button type="submit" size="sm" variant="secondary" title="Kembalikan posisi dan durasi ke baku">Atur Ulang</x-ui.button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile Cards --}}
            <div class="md:hidden space-y-3">
                @foreach ($slides as $idx => $slide)
                    @php $searchText = $slide['title'].' '.$slide['subtitle'].' '.$slide['type_label']; @endphp
                    <div
                        x-show="matches('{{ $slide['is_active_on_tv'] ? 'active' : 'hidden' }}', '{{ $slide['type'] }}', @js($searchText))"
                        class="admin-card space-y-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="space-y-1 min-w-0">
                                <span class="text-xs font-bold text-[var(--color-ink-muted)]">#{{ $slide['position'] }} · {{ $slide['type_label'] }}</span>
                                <p class="font-bold text-base">{{ $slide['title'] }}</p>
                                @if ($slide['subtitle'] !== '')
                                    <p class="text-sm text-[var(--color-ink-secondary)]">{{ $slide['subtitle'] }}</p>
                                @endif
                            </div>
                            @if ($slide['is_active_on_tv'])
                                <x-ui.badge status="visible" />
                            @elseif (! $slide['type_enabled'])
                                <x-ui.badge status="category_disabled" />
                            @else
                                <x-ui.badge status="hidden" />
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                            <form method="POST" action="{{ route('admin.display.playlist.toggle-slide') }}">
                                @csrf
                                <input type="hidden" name="slide_key" value="{{ $slide['slide_key'] }}">
                                <input type="hidden" name="visible" value="{{ $slide['slide_enabled'] ? '0' : '1' }}">
                                <x-ui.button type="submit" size="sm" :variant="$slide['slide_enabled'] ? 'danger' : 'primary'">
                                    {{ $slide['slide_enabled'] ? __('masjid.actions.hide') : __('masjid.actions.show') }}
                                </x-ui.button>
                            </form>

                            <form method="POST" action="{{ route('admin.display.playlist.reorder') }}">
                                @csrf
                                <input type="hidden" name="slide_key" value="{{ $slide['slide_key'] }}">
                                <input type="hidden" name="direction" value="up">
                                <button type="submit" @disabled($idx === 0) class="min-w-10 min-h-10 rounded border border-[var(--color-border-strong)] disabled:opacity-35 font-bold">↑</button>
                            </form>
                            <form method="POST" action="{{ route('admin.display.playlist.reorder') }}">
                                @csrf
                                <input type="hidden" name="slide_key" value="{{ $slide['slide_key'] }}">
                                <input type="hidden" name="direction" value="down">
                                <button type="submit" @disabled($idx === $totalSlides - 1) class="min-w-10 min-h-10 rounded border border-[var(--color-border-strong)] disabled:opacity-35 font-bold">↓</button>
                            </form>

                            @if ($slide['edit_url'])
                                <x-ui.button size="sm" variant="subtle" :href="$slide['edit_url']">{{ __('masjid.actions.edit') }}</x-ui.button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endsection

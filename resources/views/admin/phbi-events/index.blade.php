@extends('layouts.admin')

@section('title', __('masjid.nav.phbi_events'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.phbi_events')"
        description="Slide #5 di Layar TV — kelola hitung mundur Menuju Hari Besar Islam (PHBI). Hitung mundur berhenti otomatis setelah tanggal lewat."
    >
        <x-slot:actions>
            @if (auth()->user()->hasPermission('display.manage', $currentMosque->id))
                <form method="POST" action="{{ route('admin.display.playlist.types.update') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="single_type" value="phbi_countdown">
                    <input type="hidden" name="enabled" value="{{ $phbiSlideEnabled ? '0' : '1' }}">
                    <x-ui.button type="submit" variant="secondary">
                        {{ $phbiSlideEnabled ? 'Sembunyikan Slide PHBI di TV' : 'Tampilkan Slide PHBI di TV' }}
                    </x-ui.button>
                </form>
            @endif
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="admin-card flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-[var(--color-ink-secondary)]">
            Status Slide #5 (Menuju Hari Besar Islam) di Layar TV:
        </div>
        <x-ui.badge :status="$phbiSlideEnabled ? 'visible' : 'hidden'" :label="$phbiSlideEnabled ? 'Tampil di TV' : 'Disembunyikan dari TV'" />
    </div>

    @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
        <x-admin.form-section title="Tambah Hari Besar Islam (PHBI)">
            <form method="POST" action="{{ route('admin.phbi-events.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                @csrf
                <x-ui.input name="name" label="Nama Hari Besar (PHBI)" required help="Contoh: Menuju Awal Ramadhan 1448 H" />
                <x-ui.input name="event_date" label="Tanggal Masehi" type="date" required />
                <x-ui.input name="hijri_reference" label="Referensi Hijriah (Opsional)" help="Contoh: 1 Ramadhan 1448 H" />
                <x-ui.select name="source" label="Sumber Penetapan" :options="['khgt' => 'KHGT Muhammadiyah', 'manual' => 'Penetapan Manual']" required />
                <label class="md:col-span-2 flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="countdown_enabled" value="1" checked class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Aktifkan hitung mundur &amp; tampilkan di layar TV</span>
                </label>
                <div class="md:col-span-2 flex justify-end">
                    <x-ui.button type="submit" icon="plus">Tambah PHBI</x-ui.button>
                </div>
            </form>
        </x-admin.form-section>
    @endif

    <x-admin.form-section title="Daftar Hari Besar Islam Terjadwal" description="Ubah tanggal/nama, tampilkan atau sembunyikan per acara, atau hapus acara yang tidak diperlukan.">
        <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
            @forelse ($phbiEvents as $phbi)
                @php
                    $isHiddenInPlaylist = in_array('phbi:'.$phbi->id, $disabledSlideKeys, true);
                    $isShown = $phbi->status === 'published' && $phbi->countdown_enabled && ! $isHiddenInPlaylist;
                @endphp
                <div x-data="{ editing: false }" class="p-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-bold text-base">{{ $phbi->name }}</p>
                                <x-ui.badge :status="$isShown ? 'visible' : 'hidden'" :label="$isShown ? 'Tampil di TV' : 'Disembunyikan'" />
                            </div>
                            <p class="text-sm text-[var(--color-ink-muted)]">
                                {{ $phbi->event_date->translatedFormat('l, d F Y') }}
                                @if ($phbi->hijri_reference) · {{ $phbi->hijri_reference }} @endif
                                · {{ \Illuminate\Support\Facades\Lang::has('masjid.calendar_sources.'.$phbi->source) ? __('masjid.calendar_sources.'.$phbi->source) : strtoupper($phbi->source) }}
                            </p>
                        </div>

                        @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <form method="POST" action="{{ route('admin.phbi-events.toggle', $phbi) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm" :variant="$phbi->countdown_enabled && $phbi->status === 'published' ? 'secondary' : 'primary'">
                                        {{ $phbi->countdown_enabled && $phbi->status === 'published' ? 'Sembunyikan' : 'Tampilkan' }}
                                    </x-ui.button>
                                </form>
                                <x-ui.button type="button" size="sm" variant="subtle" @click="editing = !editing">
                                    <span x-text="editing ? 'Tutup' : 'Ubah'">Ubah</span>
                                </x-ui.button>
                                <form
                                    method="POST"
                                    action="{{ route('admin.phbi-events.destroy', $phbi) }}"
                                    data-confirm-title="Hapus Agenda PHBI?"
                                    data-confirm-message="Hapus agenda PHBI {{ $phbi->name }}?"
                                    data-confirm-button="Ya, Hapus"
                                    data-confirm-tone="danger"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                                </form>
                            </div>
                        @endif
                    </div>

                    @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                        <form
                            x-show="editing"
                            x-cloak
                            method="POST"
                            action="{{ route('admin.phbi-events.update', $phbi) }}"
                            class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 pt-3 border-t border-[var(--color-border-subtle)] bg-[var(--color-surface-subtle)]/50 p-3 rounded-[var(--radius-md)]"
                        >
                            @csrf
                            @method('PUT')
                            <x-ui.input name="name" label="Nama Hari Besar" :value="$phbi->name" required />
                            <x-ui.input name="event_date" label="Tanggal Masehi" type="date" :value="$phbi->event_date->format('Y-m-d')" required />
                            <x-ui.input name="hijri_reference" label="Referensi Hijriah" :value="$phbi->hijri_reference" />
                            <x-ui.select name="source" label="Sumber" :value="$phbi->source" :options="['khgt' => 'KHGT Muhammadiyah', 'manual' => 'Penetapan Manual']" required />
                            <x-ui.select name="status" label="Status" :value="$phbi->status" :options="['published' => 'Dipublikasikan', 'draft' => 'Draf']" required />
                            <label class="md:col-span-2 flex items-center gap-3 min-h-11 cursor-pointer self-end">
                                <input type="checkbox" name="countdown_enabled" value="1" @checked($phbi->countdown_enabled) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                                <span class="font-bold text-sm">Aktifkan Hitung Mundur di TV</span>
                            </label>
                            <div class="flex justify-end items-end gap-2">
                                <x-ui.button type="button" size="sm" variant="secondary" @click="editing = false">Batal</x-ui.button>
                                <x-ui.button type="submit" size="sm">Simpan Perubahan</x-ui.button>
                            </div>
                        </form>
                    @endif
                </div>
            @empty
                <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada hitung mundur PHBI terjadwal.</p>
            @endforelse
        </div>
    </x-admin.form-section>
@endsection

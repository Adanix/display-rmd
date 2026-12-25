@extends('layouts.admin')

@section('title', __('masjid.nav.system_settings'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.system_settings')"
        description="Konfigurasi bahasa, zona waktu, kebijakan kalender, serta hitung mundur Hari Besar Islam (PHBI)."
    />

    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-admin.form-section title="Kebijakan Sistem & Kalender">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="timezone" label="Zona Waktu IANA" :value="$mosque->timezone" required />
                <x-ui.select name="calendar_policy" label="Kebijakan Kalender Resmi" :value="$mosque->calendar_policy" :options="['khgt' => 'KHGT Muhammadiyah', 'manual' => 'Penetapan Manual Takmir']" required />
                <x-ui.select name="default_language" label="Bahasa Baku Admin" :value="$mosque->default_language" :options="['id' => 'Bahasa Indonesia', 'en' => 'English']" required />
                <x-ui.select name="display_language" label="Bahasa Baku Layar TV" :value="$mosque->display_language" :options="['id' => 'Bahasa Indonesia', 'en' => 'English']" required />
            </div>

            <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button type="submit">Simpan Pengaturan Sistem</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>

    <x-admin.form-section title="Hitung Mundur Peringatan Hari Besar Islam (PHBI)" description="Hitung mundur otomatis berakhir setelah tanggal acara lewat. Untuk mengubah atau menyembunyikan per acara, gunakan halaman khusus Hari Besar Islam (PHBI).">
        <div class="flex justify-end">
            <x-ui.button size="sm" variant="secondary" :href="route('admin.phbi-events.index')">Kelola Lengkap &amp; Edit PHBI</x-ui.button>
        </div>
        <form method="POST" action="{{ route('admin.settings.phbi.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
            @csrf
            <x-ui.input name="name" label="Nama Hari Besar (PHBI)" required help="Contoh: 1 Ramadhan 1448 H, Idul Fitri" />
            <x-ui.input name="event_date" label="Tanggal Masehi" type="date" required />
            <x-ui.input name="hijri_reference" label="Referensi Hijriah (Opsional)" />
            <x-ui.select name="source" label="Sumber Penetapan" :options="['khgt' => 'KHGT Muhammadiyah', 'manual' => 'Penetapan Manual']" required />
            <div class="md:col-span-2 lg:col-span-4 flex justify-end">
                <x-ui.button type="submit" icon="plus">Tambah Hitung Mundur PHBI</x-ui.button>
            </div>
        </form>

        <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
            @forelse ($phbiEvents as $phbi)
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <p class="font-bold">{{ $phbi->name }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $phbi->event_date->translatedFormat('d M Y') }} @if($phbi->hijri_reference) · {{ $phbi->hijri_reference }} @endif ({{ \Illuminate\Support\Facades\Lang::has('masjid.calendar_sources.'.$phbi->source) ? __('masjid.calendar_sources.'.$phbi->source) : strtoupper($phbi->source) }})</p>
                    </div>
                    <form
                        method="POST"
                        action="{{ route('admin.settings.phbi.destroy', $phbi) }}"
                        data-confirm-title="Hapus Hitung Mundur PHBI?"
                        data-confirm-message="Hapus agenda PHBI {{ $phbi->name }}?"
                        data-confirm-button="Ya, Hapus"
                        data-confirm-tone="danger"
                    >
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                    </form>
                </div>
            @empty
                <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada hitung mundur PHBI terjadwal.</p>
            @endforelse
        </div>
    </x-admin.form-section>
@endsection

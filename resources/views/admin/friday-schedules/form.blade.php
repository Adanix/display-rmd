@extends('layouts.admin')

@section('title', $schedule->exists ? 'Ubah Jadwal Jumat' : 'Tambah Jadwal Jumat')

@section('content')
    <x-admin.page-header
        :title="$schedule->exists ? 'Ubah Jadwal Jumat' : 'Tambah Jadwal Jumat'"
        description="Satu catatan unik per tanggal Jumat. Simpan sebagai draf jika nama petugas belum dikonfirmasi."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.friday-schedules.index')">{{ __('masjid.actions.back') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ $schedule->exists ? route('admin.friday-schedules.update', $schedule) : route('admin.friday-schedules.store') }}" class="space-y-6">
        @csrf
        @if ($schedule->exists)
            @method('PUT')
        @endif

        <x-admin.form-section title="Petugas & Tema Khutbah Jumat">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="friday_date" label="Tanggal Jumat" type="date" :value="$schedule->friday_date?->format('Y-m-d')" required />
                <x-ui.select name="status" label="Status Publikasi" :value="$schedule->status ?? 'draft'" :options="['draft' => 'Draf', 'published' => 'Dipublikasikan', 'cancelled' => 'Dibatalkan']" required />
                <x-ui.input name="khatib_name" label="Nama Khatib" :value="$schedule->khatib_name" required />
                <x-ui.input name="imam_name" label="Nama Imam" :value="$schedule->imam_name" required />
                <x-ui.input name="muadzin_name" label="Nama Muadzin" :value="$schedule->muadzin_name" required />
                <x-ui.input name="bilal_name" label="Nama Bilal (Opsional)" :value="$schedule->bilal_name" />
                <x-ui.input name="khutbah_theme" label="Tema / Judul Khutbah" :value="$schedule->khutbah_theme" required class="md:col-span-2" />
                <x-ui.input name="khutbah_time" label="Jam Mulai Khutbah (Wajib saat dipublikasikan)" type="time" :value="$schedule->khutbah_starts_at?->setTimezone($currentMosque->timezone)->format('H:i')" />
                <x-ui.input name="prayer_time" label="Jam Mulai Sholat Jumat (Wajib saat dipublikasikan)" type="time" :value="$schedule->prayer_starts_at?->setTimezone($currentMosque->timezone)->format('H:i')" />
                <x-ui.select name="poster_media_id" label="Poster Opsional" placeholder="-- Tanpa poster --" :value="$schedule->poster_media_id" :options="$mediaAssets->pluck('title', 'id')->all()" />
            </div>

            <x-ui.textarea name="notes" label="Catatan Singkat (Opsional)" rows="3" :value="$schedule->notes" />

            <div class="flex flex-wrap justify-end gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button variant="secondary" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
                <x-ui.button type="submit">Simpan Jadwal Jumat</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

@extends('layouts.admin')

@section('title', $schedule->exists ? 'Ubah Jadwal Jumat' : 'Tambah Jadwal Jumat')

@section('content')
    <x-admin.page-header
        :title="$schedule->exists ? 'Ubah Jadwal Sholat Jumat' : 'Tambah Jadwal Sholat Jumat'"
        description="Satu catatan unik per tanggal Jumat. Imam dan Khatib disatukan sebagai satu petugas."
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

        <x-admin.form-section title="Petugas Sholat Jumat">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="friday_date" label="Tanggal Jumat" type="date" :value="$schedule->friday_date?->format('Y-m-d')" required />
                <x-ui.select name="status" label="Status Publikasi" :value="$schedule->status ?? 'published'" :options="['published' => 'Dipublikasikan (Tampil di TV)', 'draft' => 'Draf (Belum Tampil)', 'cancelled' => 'Dibatalkan']" required />
                <x-ui.input name="khatib_name" label="Nama Imam & Khatib" :value="$schedule->khatib_name" required help="Petugas merangkap sebagai Imam sekaligus Khatib Jumat." />
                <x-ui.input name="muadzin_name" label="Nama Muadzin" :value="$schedule->muadzin_name" required />
            </div>

            <x-ui.textarea name="notes" label="Catatan Singkat (Opsional)" rows="2" :value="$schedule->notes" />

            <div class="flex flex-wrap justify-end gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button variant="secondary" :href="route('admin.friday-schedules.index')">{{ __('masjid.actions.cancel') }}</x-ui.button>
                <x-ui.button type="submit">Simpan Jadwal Jumat</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

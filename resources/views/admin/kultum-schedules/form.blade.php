@extends('layouts.admin')

@section('title', $schedule->exists ? 'Ubah Jadwal Kultum' : 'Tambah Jadwal Kultum')

@section('content')
    <x-admin.page-header
        :title="$schedule->exists ? 'Ubah Jadwal Kultum' : 'Tambah Jadwal Kultum'"
        description="Isi sesi kultum (Malam Ahad ba'da Maghrib atau Jumat Pagi ba'da Subuh), tanggal, dan nama penceramah."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.kultum-schedules.index')">{{ __('masjid.actions.back') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ $schedule->exists ? route('admin.kultum-schedules.update', $schedule) : route('admin.kultum-schedules.store') }}" class="space-y-6">
        @csrf
        @if ($schedule->exists)
            @method('PUT')
        @endif

        <x-admin.form-section title="Informasi Jadwal Kultum">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.select
                    name="slot"
                    label="Sesi Kultum"
                    :value="$schedule->slot?->value ?? 'malam_ahad'"
                    :options="collect($slots)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                    required
                />
                <x-ui.input name="schedule_date" label="Tanggal" type="date" :value="$schedule->schedule_date?->format('Y-m-d')" required />
                <x-ui.input name="speaker_name" label="Nama Penceramah" :value="$schedule->speaker_name" required />
                <x-ui.select name="status" label="Status Publikasi" :value="$schedule->status ?? 'published'" :options="['published' => 'Dipublikasikan (Tampil di TV)', 'draft' => 'Draf (Belum Tampil)', 'cancelled' => 'Dibatalkan']" required />
                <x-ui.input name="topic" label="Tema / Materi Singkat (Opsional)" :value="$schedule->topic" wrapper-class="md:col-span-2" />
            </div>

            <x-ui.textarea name="notes" label="Catatan (Opsional)" rows="2" :value="$schedule->notes" />

            <div class="flex flex-wrap justify-end gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button variant="secondary" :href="route('admin.kultum-schedules.index')">{{ __('masjid.actions.cancel') }}</x-ui.button>
                <x-ui.button type="submit">Simpan Jadwal Kultum</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

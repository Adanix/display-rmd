@extends('layouts.admin')

@section('title', $event->exists ? 'Ubah Kegiatan' : 'Tambah Kegiatan & Kajian')

@section('content')
    <x-admin.page-header
        :title="$event->exists ? 'Ubah Kegiatan & Kajian' : 'Tambah Kegiatan & Kajian'"
        description="Isi detail acara secara jelas agar mudah dibaca dari jarak jauh di layar TV 55 inci."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.events.index')">{{ __('masjid.actions.back') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ $event->exists ? route('admin.events.update', $event) : route('admin.events.store') }}" class="space-y-6">
        @csrf
        @if ($event->exists)
            @method('PUT')
        @endif

        <x-admin.form-section title="Informasi Utama Kegiatan">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="title" label="Judul Kegiatan" :value="$contentItem->title" required class="md:col-span-2" />
                <x-ui.select name="category" label="Kategori" :value="$event->category?->value ?? 'kajian'" :options="collect($categories)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" required />
                <x-ui.select name="audience" label="Sasaran Jamaah" :value="$event->audience?->value ?? 'umum'" :options="collect($audiences)->mapWithKeys(fn ($a) => [$a->value => $a->label()])->all()" required />
                <x-ui.input name="speaker_name" label="Ustadz / Pemateri" :value="$event->speaker_name" />
                <x-ui.input name="venue" label="Lokasi / Ruang" :value="$event->venue" />
                <x-ui.input name="theme" label="Tema Kajian" :value="$event->theme" />
                <x-ui.input name="book_title" label="Kitab Rujukan (Opsional)" :value="$event->book_title" />
                <x-ui.input name="starts_at" label="Waktu Mulai" type="datetime-local" :value="$event->starts_at?->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
                <x-ui.input name="ends_at" label="Waktu Selesai" type="datetime-local" :value="$event->ends_at?->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
            </div>

            <x-ui.textarea name="description" label="Deskripsi Singkat" rows="4" :value="$contentItem->body" />
        </x-admin.form-section>

        <x-admin.form-section title="Poster & Jadwal Publikasi TV">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.select name="poster_media_id" label="Poster Disetujui (Opsional)" placeholder="-- Tanpa poster --" :value="$event->poster_media_id" :options="$mediaAssets->pluck('title', 'id')->all()" />
                <x-ui.select name="status" label="Status Publikasi" :value="$contentItem->status?->value ?? 'draft'" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" required />
                <x-ui.input name="publish_at" label="Mulai Tampil di TV (Opsional)" type="datetime-local" :value="$contentItem->publish_at?->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" />
                <x-ui.input name="unpublish_at" label="Berhenti Tampil di TV (Opsional)" type="datetime-local" :value="$contentItem->unpublish_at?->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" />
            </div>

            <div class="flex flex-wrap justify-end gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button variant="secondary" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
                <x-ui.button type="submit">Simpan Kegiatan</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

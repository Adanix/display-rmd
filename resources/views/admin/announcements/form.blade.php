@extends('layouts.admin')

@section('title', $announcement->exists ? 'Ubah Pengumuman' : 'Buat Pengumuman')

@section('content')
    <x-admin.page-header
        :title="$announcement->exists ? 'Ubah Pengumuman' : 'Buat Pengumuman'"
        description="Batas masa tayang baku: Umum 30 hari, Lelayu/Hilang 72 jam, Parkir 4 jam. Informasi kontak pribadi tidak ditampilkan kecuali dikonfirmasi."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.announcements.index')">{{ __('masjid.actions.back') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ $announcement->exists ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}" class="space-y-6">
        @csrf
        @if ($announcement->exists)
            @method('PUT')
        @endif

        <x-admin.form-section title="Isi Pengumuman">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="title" label="Judul Pengumuman" :value="$contentItem->title" required class="md:col-span-2" />
                <x-ui.select name="category" label="Kategori" :value="$announcement->category?->value ?? 'general'" :options="collect($categories)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" required />
                <x-ui.select name="severity" label="Tingkat Prioritas" :value="$announcement->severity?->value ?? 'standard'" :options="['standard' => 'Standar (Normal)', 'urgent' => 'Mendesak (Prioritas Awal, tidak menginterupsi ibadah)']" required />
                <x-ui.input name="starts_at" label="Mulai Tayang" type="datetime-local" :value="($contentItem->starts_at ?? now())->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
                <x-ui.input name="ends_at" label="Berakhir Tayang" type="datetime-local" :value="($contentItem->ends_at ?? now()->addHours(24))->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
            </div>

            <x-ui.textarea name="body" label="Isi Pengumuman (Maks 1500 karakter)" rows="4" :value="$contentItem->body" required />

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.select name="status" label="Status Publikasi" :value="$contentItem->status?->value ?? 'draft'" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" required />
                <x-ui.select name="poster_media_id" label="Gambar Opsional" placeholder="-- Tanpa gambar --" :value="$announcement->poster_media_id" :options="$mediaAssets->pluck('title', 'id')->all()" />
                <x-ui.input name="extension_reason" label="Alasan Perpanjangan (Wajib jika melampaui batas jam baku)" :value="$announcement->extension_reason" class="md:col-span-2" />
            </div>

            <div class="p-4 rounded-[var(--radius-md)] bg-[var(--color-surface-subtle)] border border-[var(--color-border-subtle)] space-y-3">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="public_contact_confirmed" value="1" @checked($announcement->public_contact_confirmed) class="w-5 h-5 mt-0.5 accent-[var(--color-brand-primary)]">
                    <span class="text-sm font-bold">Saya mengonfirmasi bahwa nomor kontak di bawah ini telah mendapat izin eksplisit untuk ditampilkan secara publik di layar TV.</span>
                </label>
                <x-ui.input name="public_contact_info" label="Kontak Publik (Opsional, hanya tampil jika kotak di atas dicentang)" :value="$announcement->public_contact_info" />
            </div>

            <div class="flex justify-end gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button type="submit">Simpan Pengumuman</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

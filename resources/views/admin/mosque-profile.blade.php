@extends('layouts.admin')

@section('title', __('masjid.nav.mosque_profile'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.mosque_profile')"
        description="Identitas resmi masjid yang ditampilkan di header layar TV (nama, logo, alamat singkat, dan kontak sekretariat opsional)."
    />

    <form method="POST" action="{{ route('admin.mosque-profile.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-admin.form-section title="Identitas Masjid">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="name" label="Nama Resmi Masjid" :value="$mosque->name" required />
                <x-ui.input name="short_address" label="Alamat Singkat (Tampil di Header TV)" :value="$mosque->short_address" required />
                <x-ui.input name="contact_phone" label="Nomor Kontak Sekretariat (Opsional)" :value="$mosque->contact_phone" />
                <div class="flex items-center gap-3.5 rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-surface-subtle)] px-3.5 py-2.5">
                    <x-mosque-logo class="w-11 h-11 shrink-0 text-[var(--color-brand-primary)]" />
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-[var(--color-ink-primary)]">Logo Masjid (SVG Aktif)</p>
                        <p class="text-xs text-[var(--color-ink-muted)] truncate">public/assets/svg/logo-masjid.svg — warna otomatis mengikuti tema TV.</p>
                    </div>
                </div>
                <x-ui.input name="timezone" label="Zona Waktu IANA" :value="$mosque->timezone" required />
                <x-ui.select name="display_language" label="Bahasa Layar TV" :value="$mosque->display_language" :options="['id' => 'Bahasa Indonesia', 'en' => 'English']" required />
                <x-ui.select name="default_language" label="Bahasa Baku Dasbor" :value="$mosque->default_language" :options="['id' => 'Bahasa Indonesia', 'en' => 'English']" required />
            </div>

            <x-ui.textarea name="full_address" label="Alamat Lengkap (Opsional)" rows="3" :value="$mosque->full_address" />

            <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                <input type="checkbox" name="show_contact_on_tv" value="1" @checked($mosque->show_contact_on_tv) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                <span class="font-bold text-[15px]">Izinkan nomor kontak sekretariat tampil di layar TV publik</span>
            </label>

            @if (auth()->user()->hasPermission('mosque.manage', $currentMosque->id))
                <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                    <x-ui.button type="submit">Simpan Profil Masjid</x-ui.button>
                </div>
            @endif
        </x-admin.form-section>
    </form>
@endsection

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
                <x-ui.select name="logo_media_id" label="Logo Masjid Disetujui" placeholder="-- Tanpa logo (tampilkan teks saja) --" :value="$mosque->logo_media_id" :options="$logos->pluck('title', 'id')->all()" />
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

@extends('layouts.admin')

@section('title', __('masjid.nav.display_settings'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.display_settings')"
        description="Konfigurasi durasi slide, teks berjalan (running text), pin QRIS, dan bahasa tampilan layar TV."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="list" :href="route('admin.display.playlist.index')">
                {{ __('masjid.nav.playlist') }}
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ route('admin.display.settings.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-admin.form-section title="Pengaturan Layar & Transisi">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="default_slide_duration_seconds" label="Durasi Slide Baku (15–90 detik)" type="number" min="15" max="90" :value="$settings['default_slide_duration_seconds']" required />
                <x-ui.select name="display_language" label="Bahasa Utama Layar TV" :value="$settings['display_language']" :options="['id' => 'Bahasa Indonesia (Disarankan)', 'en' => 'English']" required />
                <x-ui.input name="ticker_speed_px_per_sec" label="Kecepatan Teks Berjalan (18–36 px/detik)" type="number" min="18" max="36" :value="$settings['ticker_speed_px_per_sec']" required help="Baku: 28 px/detik agar nyaman dibaca jamaah lanjut usia." />
                <x-ui.input name="ticker_pause_seconds" label="Jeda Antar Pesan Teks Berjalan (detik)" type="number" min="1" max="10" :value="$settings['ticker_pause_seconds']" required />
                <x-ui.input name="ticker_static_interval_seconds" label="Interval Mode Statis Teks Berjalan (detik)" type="number" min="6" max="30" :value="$settings['ticker_static_interval_seconds']" required />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="show_ticker" value="1" @checked($settings['show_ticker']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Tampilkan pita teks berjalan pada mode normal</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="ticker_static_mode" value="1" @checked($settings['ticker_static_mode']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Gunakan mode statis (tanpa gerakan geser)</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="qris_pin_enabled" value="1" @checked($settings['qris_pin_enabled']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Sematkan QRIS terverifikasi di area khusus</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="friday_show_next_week" value="1" @checked($settings['friday_show_next_week']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Tampilkan juga jadwal Jumat pekan berikutnya</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="hide_cursor_kiosk" value="1" @checked($settings['hide_cursor_kiosk']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Sembunyikan kursor mouse pada mode TV kiosk</span>
                </label>
            </div>

            <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button type="submit">Simpan Pengaturan Tampilan</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>

    <x-admin.form-section title="Daftar Pesan Teks Berjalan (Running Text)" description="Maksimal 180 karakter per pesan. Jangan cantumkan data pribadi donatur atau nominal kas yang belum disetujui.">
        <form method="POST" action="{{ route('admin.display.running-texts.store') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            @csrf
            <div class="md:col-span-7">
                <x-ui.input name="text" label="Teks Pesan Baru (Maks 180 karakter)" maxlength="180" required />
            </div>
            <div class="md:col-span-2">
                <x-ui.input name="priority" label="Prioritas" type="number" min="0" max="100" value="10" />
            </div>
            <div class="md:col-span-3">
                <x-ui.button type="submit" icon="plus" class="w-full">Tambah Pesan</x-ui.button>
            </div>
        </form>

        <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
            @forelse ($runningTexts as $rt)
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-bold text-[15px]">{{ $rt->text }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">Prioritas: {{ $rt->priority }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.display.running-texts.destroy', $rt) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                    </form>
                </div>
            @empty
                <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada pesan teks berjalan.</p>
            @endforelse
        </div>
    </x-admin.form-section>
@endsection

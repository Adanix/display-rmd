@extends('layouts.admin')

@section('title', __('masjid.nav.display_settings'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.display_settings')"
        description="Konfigurasi durasi slide, kecepatan & gaya teks berjalan (running text), serta daftar pesan yang tampil di bagian bawah layar TV."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="list" :href="route('admin.display.playlist.index')">
                {{ __('masjid.nav.playlist') }}
            </x-ui.button>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">
                {{ __('masjid.actions.preview_tv') }}
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ route('admin.display.settings.update') }}" class="space-y-6" x-data="{ speed: {{ (int) $settings['ticker_speed_px_per_sec'] }} }">
        @csrf
        @method('PUT')

        <x-admin.form-section title="Pengaturan Layar, Transisi & Kecepatan Teks Berjalan">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="default_slide_duration_seconds" label="Durasi Slide Baku (15–90 detik)" type="number" min="15" max="90" :value="$settings['default_slide_duration_seconds']" required />
                <x-ui.select name="display_language" label="Bahasa Utama Layar TV" :value="$settings['display_language']" :options="['id' => 'Bahasa Indonesia (Disarankan)', 'en' => 'English']" required />

                {{-- Interactive Running Text Speed Control --}}
                <div class="md:col-span-2 p-4 rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-surface-subtle)]/40 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label for="ticker_speed_input" class="text-[15px] font-bold">
                            Kecepatan Teks Berjalan: <span class="text-[var(--color-brand-primary)] tabular-nums" x-text="speed + ' px/detik'"></span>
                        </label>
                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" @click="speed = 35" :class="speed <= 45 ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] border-[var(--color-border-strong)]'" class="px-3 py-1 text-xs font-bold rounded border">Lambat (35)</button>
                            <button type="button" @click="speed = 60" :class="speed > 45 && speed <= 80 ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] border-[var(--color-border-strong)]'" class="px-3 py-1 text-xs font-bold rounded border">Sedang (60)</button>
                            <button type="button" @click="speed = 100" :class="speed > 80 ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] border-[var(--color-border-strong)]'" class="px-3 py-1 text-xs font-bold rounded border">Cepat (100)</button>
                        </div>
                    </div>
                    <div class="flex items-center gap-4">
                        <input
                            type="range"
                            min="18"
                            max="160"
                            step="1"
                            x-model.number="speed"
                            aria-label="Penggeser kecepatan teks berjalan"
                            class="flex-1 accent-[var(--color-brand-primary)]"
                        >
                        <input
                            id="ticker_speed_input"
                            name="ticker_speed_px_per_sec"
                            type="number"
                            min="18"
                            max="160"
                            x-model.number="speed"
                            required
                            class="w-24 min-h-11 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)] tabular-nums font-bold"
                        >
                    </div>
                    <p class="text-xs text-[var(--color-ink-muted)]">Rentang 18–160 px/detik. Nilai 50–65 px/detik nyaman dibaca pada TV 43–55 inci.</p>
                </div>

                <x-ui.input name="ticker_pause_seconds" label="Jeda Antar Siklus Teks Berjalan (0–15 detik)" type="number" min="0" max="15" :value="$settings['ticker_pause_seconds']" required help="Jeda diam sebelum seluruh teks mulai bergulir ulang (0 = tanpa jeda)." />
                <x-ui.input name="ticker_static_interval_seconds" label="Interval Mode Statis Teks Berjalan (6–30 detik)" type="number" min="6" max="30" :value="$settings['ticker_static_interval_seconds']" required help="Durasi tampil per pesan saat mode statis aktif." />
                <x-ui.select name="ticker_separator" label="Pemisah Antar Pesan Teks Berjalan" :value="$settings['ticker_separator'] ?? '•'" :options="['•' => 'Titik ( • )', '✦' => 'Bintang ( ✦ )', '—' => 'Garis Panjang ( — )', '|' => 'Garis Tegak ( | )']" required />
                <x-ui.select name="ticker_font_scale" label="Ukuran Huruf Teks Berjalan" :value="$settings['ticker_font_scale'] ?? 'normal'" :options="['sm' => 'Kecil / Ringkas', 'normal' => 'Normal (Disarankan)', 'lg' => 'Besar (Jarak Baca Jauh)']" required />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="show_ticker" value="1" @checked($settings['show_ticker']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Tampilkan pita teks berjalan pada mode normal</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="ticker_static_mode" value="1" @checked($settings['ticker_static_mode']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Gunakan mode statis bergantian (tanpa gerakan geser)</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="qris_pin_enabled" value="1" @checked($settings['qris_pin_enabled']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Sematkan QRIS terverifikasi di area khusus</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="friday_show_next_week" value="1" @checked($settings['friday_show_next_week']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Tampilkan slide terpisah untuk Jumat pekan berikutnya</span>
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

    <x-admin.form-section title="Daftar Pesan Teks Berjalan (Running Text)" description="Tambah, ubah teks, atur urutan, aktif/nonaktifkan, jadwalkan waktu tayang opsional, atau hapus pesan (maks 180 karakter per pesan).">
        <form method="POST" action="{{ route('admin.display.running-texts.store') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            @csrf
            <div class="md:col-span-6">
                <x-ui.input name="text" label="Teks Pesan Baru (Maks 180 karakter)" maxlength="180" required />
            </div>
            <div class="md:col-span-2">
                <x-ui.input name="priority" label="Prioritas" type="number" min="0" max="100" value="10" />
            </div>
            <div class="md:col-span-2">
                <x-ui.input name="starts_at" label="Mulai Tayang (Opsional)" type="datetime-local" />
            </div>
            <div class="md:col-span-2">
                <x-ui.input name="ends_at" label="Berakhir (Opsional)" type="datetime-local" />
            </div>
            <div class="md:col-span-8">
                <label class="inline-flex items-center gap-2.5 min-h-11 cursor-pointer">
                    <input type="checkbox" name="enabled" value="1" checked class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-sm">Langsung aktifkan pesan di layar TV</span>
                </label>
            </div>
            <div class="md:col-span-4 flex justify-end">
                <x-ui.button type="submit" icon="plus" class="w-full sm:w-auto">Tambah Pesan</x-ui.button>
            </div>
        </form>

        @php $rtTotal = $runningTexts->count(); @endphp
        <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
            @forelse ($runningTexts as $idx => $rt)
                <div x-data="{ editing: false }" @class(['p-4 space-y-3', 'bg-[var(--color-neutral-bg)]/40' => ! $rt->enabled])>
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-bold tabular-nums px-2 py-0.5 rounded bg-[var(--color-surface-subtle)] border border-[var(--color-border-subtle)]">#{{ $idx + 1 }}</span>
                                <x-ui.badge :status="$rt->enabled ? 'visible' : 'hidden'" :label="$rt->enabled ? 'Aktif' : 'Nonaktif'" />
                                <span class="text-xs text-[var(--color-ink-muted)]">Prioritas: {{ $rt->priority }}</span>
                                @if ($rt->starts_at || $rt->ends_at)
                                    <span class="text-xs text-[var(--color-ink-muted)]">
                                        Jadwal:
                                        {{ $rt->starts_at ? $rt->starts_at->setTimezone($currentMosque->timezone)->format('d M Y H:i') : 'Sekarang' }}
                                        –
                                        {{ $rt->ends_at ? $rt->ends_at->setTimezone($currentMosque->timezone)->format('d M Y H:i') : 'Seterusnya' }}
                                    </span>
                                @endif
                            </div>
                            <p class="font-bold text-[15px] break-words">{{ $rt->text }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            <form method="POST" action="{{ route('admin.display.running-texts.reorder', $rt) }}">
                                @csrf
                                <input type="hidden" name="direction" value="up">
                                <button type="submit" @disabled($idx === 0) title="Geser naik" class="min-w-9 min-h-9 rounded border border-[var(--color-border-strong)] bg-[var(--color-surface)] disabled:opacity-35 hover:bg-[var(--color-surface-subtle)] font-bold">↑</button>
                            </form>
                            <form method="POST" action="{{ route('admin.display.running-texts.reorder', $rt) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <button type="submit" @disabled($idx === $rtTotal - 1) title="Geser turun" class="min-w-9 min-h-9 rounded border border-[var(--color-border-strong)] bg-[var(--color-surface)] disabled:opacity-35 hover:bg-[var(--color-surface-subtle)] font-bold">↓</button>
                            </form>
                            <form method="POST" action="{{ route('admin.display.running-texts.toggle', $rt) }}">
                                @csrf
                                <x-ui.button type="submit" size="sm" :variant="$rt->enabled ? 'secondary' : 'primary'">
                                    {{ $rt->enabled ? 'Nonaktifkan' : 'Aktifkan' }}
                                </x-ui.button>
                            </form>
                            <x-ui.button type="button" size="sm" variant="subtle" @click="editing = !editing">
                                <span x-text="editing ? 'Tutup' : 'Ubah'">Ubah</span>
                            </x-ui.button>
                            <form method="POST" action="{{ route('admin.display.running-texts.destroy', $rt) }}" onsubmit="return confirm('Hapus pesan teks berjalan ini?')">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                            </form>
                        </div>
                    </div>

                    {{-- Inline Edit Form --}}
                    <form
                        x-show="editing"
                        x-cloak
                        method="POST"
                        action="{{ route('admin.display.running-texts.update', $rt) }}"
                        class="grid grid-cols-1 md:grid-cols-12 gap-3 pt-3 border-t border-[var(--color-border-subtle)] bg-[var(--color-surface-subtle)]/50 p-3 rounded-[var(--radius-md)]"
                    >
                        @csrf
                        @method('PUT')
                        <div class="md:col-span-12">
                            <x-ui.input name="text" label="Ubah Isi Pesan (Maks 180 karakter)" maxlength="180" :value="$rt->text" required />
                        </div>
                        <div class="md:col-span-3">
                            <x-ui.input name="priority" label="Prioritas" type="number" min="0" max="100" :value="$rt->priority" />
                        </div>
                        <div class="md:col-span-4">
                            <x-ui.input name="starts_at" label="Mulai Tayang (Opsional)" type="datetime-local" :value="$rt->starts_at?->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" />
                        </div>
                        <div class="md:col-span-5">
                            <x-ui.input name="ends_at" label="Berakhir (Opsional)" type="datetime-local" :value="$rt->ends_at?->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" />
                        </div>
                        <div class="md:col-span-7 flex items-center">
                            <label class="inline-flex items-center gap-2.5 min-h-10 cursor-pointer">
                                <input type="checkbox" name="enabled" value="1" @checked($rt->enabled) class="w-4 h-4 accent-[var(--color-brand-primary)]">
                                <span class="text-sm font-bold">Aktif tampil di layar TV</span>
                            </label>
                        </div>
                        <div class="md:col-span-5 flex justify-end gap-2">
                            <x-ui.button type="button" size="sm" variant="secondary" @click="editing = false">Batal</x-ui.button>
                            <x-ui.button type="submit" size="sm">Simpan Perubahan</x-ui.button>
                        </div>
                    </form>
                </div>
            @empty
                <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada pesan teks berjalan.</p>
            @endforelse
        </div>
    </x-admin.form-section>
@endsection

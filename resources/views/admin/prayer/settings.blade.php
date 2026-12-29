@extends('layouts.admin')

@section('title', __('masjid.nav.prayer_settings'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.prayer_settings')"
        description="Tetapkan koordinat resmi masjid, kebijakan kalender KHGT, koreksi menit, dan durasi Pra-Adzan, Iqamah, serta Mode Redup Sholat."
    />

    <form method="POST" action="{{ route('admin.prayer.settings.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-admin.form-section title="Lokasi & Sumber Jadwal" description="Koordinat dan kebijakan kalender wajib disetujui takmir sebelum jadwal dipublikasikan.">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.select name="source" label="Sumber Jadwal Resmi" :value="$rule->source" :options="['khgt' => 'API KHGT Muhammadiyah', 'manual' => 'Manual Terverifikasi']" required />
                <x-ui.select name="hijri_rollover_policy" label="Pergantian Tanggal Hijriah" :value="$rule->hijri_rollover_policy" :options="['after_maghrib' => 'Setelah waktu Maghrib (disarankan)', 'civil_midnight' => 'Tengah malam sipil (00:00 — baku KHGT)']" required />
                <x-ui.input name="location_name" label="Nama Lokasi / Kota Masjid" :value="$rule->location_name" />
                <x-ui.input name="timezone" label="Zona Waktu IANA" :value="$rule->timezone" required help="Contoh: Asia/Jakarta, Asia/Makassar, Asia/Jayapura." />
                <x-ui.input name="latitude" label="Lintang" type="number" step="0.0000001" :value="$rule->latitude" required />
                <x-ui.input name="longitude" label="Bujur" type="number" step="0.0000001" :value="$rule->longitude" required />
            </div>
        </x-admin.form-section>

        <x-admin.form-section title="Durasi Mode Ibadah Otomatis (Menit)" description="Hanya berlaku untuk 5 sholat wajib (Subuh, Dzuhur, Ashar, Maghrib, Isya).">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <x-ui.input name="adhan_fallback_minutes" label="Durasi Layar Adzan Cadangan (2–8 menit)" type="number" min="2" max="8" :value="$rule->adhan_fallback_minutes" required />
                <x-ui.input name="friday_suppression_start" label="Mulai Penahanan Dzuhur Jumat" type="time" :value="$rule->friday_suppression_start" required />
                <x-ui.input name="friday_suppression_end" label="Akhir Penahanan Dzuhur Jumat" type="time" :value="$rule->friday_suppression_end" required />
            </div>

            <div class="overflow-x-auto border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-[var(--color-surface-subtle)] text-sm font-bold">
                        <tr>
                            <th class="px-4 py-3">Sholat Wajib</th>
                            <th class="px-4 py-3">Pra-Adzan (0–30m)</th>
                            <th class="px-4 py-3">Iqamah (0–45m, 0 = langsung)</th>
                            <th class="px-4 py-3">Redup Sholat (5–45m)</th>
                            <th class="px-4 py-3">Koreksi Menit (-15..+15)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--color-border-subtle)]">
                        @foreach (['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $p)
                            <tr>
                                <td class="px-4 py-3 font-bold">{{ __('masjid.prayers.'.$p) }}</td>
                                <td class="px-4 py-2">
                                    <input type="number" name="pre_adhan_minutes[{{ $p }}]" min="0" max="30" value="{{ old("pre_adhan_minutes.{$p}", $rule->pre_adhan_minutes[$p] ?? 10) }}" required class="w-24 min-h-11 px-3 border border-[var(--color-border-strong)] rounded">
                                </td>
                                <td class="px-4 py-2">
                                    <input type="number" name="iqamah_minutes[{{ $p }}]" min="0" max="45" value="{{ old("iqamah_minutes.{$p}", $rule->iqamah_minutes[$p] ?? ($p === 'isya' ? 0 : 10)) }}" required class="w-24 min-h-11 px-3 border border-[var(--color-border-strong)] rounded">
                                </td>
                                <td class="px-4 py-2">
                                    <input type="number" name="dim_minutes[{{ $p }}]" min="5" max="45" value="{{ old("dim_minutes.{$p}", $rule->dim_minutes[$p] ?? 12) }}" required class="w-24 min-h-11 px-3 border border-[var(--color-border-strong)] rounded">
                                </td>
                                <td class="px-4 py-2">
                                    <input type="number" name="correction_minutes[{{ $p }}]" min="-15" max="15" value="{{ old("correction_minutes.{$p}", $rule->correction_minutes[$p] ?? 0) }}" class="w-24 min-h-11 px-3 border border-[var(--color-border-strong)] rounded">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
                <x-ui.input name="dim_minutes[jumuah]" label="Durasi Redup Sholat Jumat (5–60m)" type="number" min="5" max="60" :value="$rule->dim_minutes['jumuah'] ?? 15" required />
                <x-ui.input name="imsak_offset_minutes" label="Selisih Cadangan Imsak (Subuh - menit)" type="number" min="1" max="30" :value="$rule->imsak_offset_minutes" required help="Pengaturan lokal jika API tidak mengembalikan Imsak." />
                <x-ui.input name="dhuha_offset_minutes" label="Selisih Cadangan Dhuha (Terbit + menit)" type="number" min="5" max="45" :value="$rule->dhuha_offset_minutes" required help="Pengaturan lokal jika API tidak mengembalikan Dhuha." />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="derive_imsak_fallback" value="1" @checked($rule->derive_imsak_fallback) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Izinkan turunan Imsak lokal saat API kosong</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="derive_dhuha_fallback" value="1" @checked($rule->derive_dhuha_fallback) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Izinkan turunan Dhuha lokal saat API kosong</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="adhan_enabled" value="1" @checked($rule->enabled_audio['adhan_enabled'] ?? true) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Aktifkan bunyi penanda 10 detik sebelum Adzan ("tit tit" durasi 10 detik)</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="show_dim_clock" value="1" @checked($rule->show_dim_clock) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Tampilkan jam sangat redup saat Mode Redup Sholat</span>
                </label>
            </div>

            <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button type="submit">Simpan Pengaturan Sholat</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

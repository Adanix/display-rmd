@extends('layouts.admin')

@section('title', __('masjid.nav.display_settings'))

@section('content')
    @php
        $activeTheme = $settings['theme'] ?? 'sky';
        $activeTimeMode = $settings['time_mode'] ?? (($settings['auto_night_mode'] ?? true) ? 'auto' : 'day');
        $timeModeLabels = [
            'auto' => 'Otomatis (Siang Syuruq–Maghrib, Malam Senja Lembut setelah Maghrib)',
            'day' => 'Selalu Siang (Palet Cerah Lembut)',
            'night' => 'Selalu Malam (Senja Lembut Nyaman)',
        ];
        $swatchRoleLabels = ['Latar', 'Aksen & Info', 'Hitung Mundur', 'Saldo Kas'];
        $themeSwatches = [
            'sky' => [
                'title' => 'Biru Langit',
                'sub' => 'Gradasi Biru Langit Lembut & Navy (#0F3557)',
                'day' => ['#9FD3F7', '#1F6DB0', '#8CCBF5', '#BFE4FC'],
                'night' => ['#4B8CC4', '#16548C', '#6BB3E8', '#A3D4F8'],
            ],
            'navy' => [
                'title' => 'Safir Lembut',
                'sub' => 'Gradasi Biru Safir & Putih Es',
                'day' => ['#8CB7E8', '#153E75', '#86B3E8', '#B9D6F8'],
                'night' => ['#3D6294', '#102F5C', '#6A98D1', '#9EC2EE'],
            ],
            'paper' => [
                'title' => 'Toska Mint',
                'sub' => 'Gradasi Hijau Mint & Toska Lembut',
                'day' => ['#9AD9CF', '#0D6B6D', '#8AD4C9', '#B9E8E0'],
                'night' => ['#3D8A84', '#0A5355', '#68B8AE', '#9CD8CF'],
            ],
            'nusantara' => [
                'title' => 'Giok Nusantara',
                'sub' => 'Gradasi Hijau Giok & Sage Lembut',
                'day' => ['#9DD5B5', '#1E6B4D', '#8ED0AB', '#BCE6CE'],
                'night' => ['#3D8463', '#16543C', '#6BB48E', '#9DD7B8'],
            ],
            'walnut' => [
                'title' => 'Pasir Hangat',
                'sub' => 'Gradasi Krem Hangat & Kayu Lembut',
                'day' => ['#E5C59E', '#8A5328', '#E6C196', '#F0D6B6'],
                'night' => ['#8F6540', '#6E3F1C', '#D2A677', '#E2BE96'],
            ],
        ];
        $adabItems = $settings['adab_items'] ?? \App\Models\DisplaySetting::DEFAULT_ADAB_ITEMS;
        $adabItems = array_pad(array_slice($adabItems, 0, 4), 4, '');
        $leftQuotes = $settings['left_quotes'] ?? \App\Models\DisplaySetting::DEFAULT_QUOTES;
        if (! is_array($leftQuotes) || $leftQuotes === []) {
            $leftQuotes = \App\Models\DisplaySetting::DEFAULT_QUOTES;
        }
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.display_settings')"
        description="Atur tema warna layar TV utama (/), mode siang/malam, durasi slide, kecepatan teks berjalan, serta daftar pesan pengumuman bawah."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="tv" :href="route('home')" target="_blank" rel="noopener">
                Buka Layar Utama (/)
            </x-ui.button>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">
                {{ __('masjid.actions.preview_tv') }}
            </x-ui.button>
            <x-ui.button variant="secondary" icon="list" :href="route('admin.display.playlist.index')">
                {{ __('masjid.nav.playlist') }}
            </x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Section 1: Dedicated Instant Theme & Day/Night Mode Form --}}
    <form
        method="POST"
        action="{{ route('admin.display.apply-theme') }}"
        x-data="{
            theme: '{{ $activeTheme }}',
            timeMode: '{{ $activeTimeMode }}',
            savedTheme: '{{ $activeTheme }}',
            savedTimeMode: '{{ $activeTimeMode }}',
            get hasChanges() {
                return this.theme !== this.savedTheme || this.timeMode !== this.savedTimeMode;
            }
        }"
    >
        @csrf

        <x-admin.form-section
            title="Tema Warna & Mode Siang/Malam Layar TV"
            description="Mengubah tema secara langsung pada layar publik utama (/) dan seluruh perangkat TV masjid yang terhubung."
        >
            {{-- Active Theme Status Banner --}}
            <div class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-[var(--radius-md)] bg-[var(--color-info-bg)]/70 border border-[var(--color-info-fg)]/25">
                <div class="space-y-0.5 text-sm">
                    <p class="font-bold text-[var(--color-info-fg)]">
                        Tema Aktif di Layar Utama (/):
                        <span class="underline">{{ $themeSwatches[$activeTheme]['title'] ?? $activeTheme }}</span>
                    </p>
                    <p class="text-[var(--color-ink-secondary)]">
                        Mode waktu aktif: <strong>{{ $timeModeLabels[$activeTimeMode] ?? $activeTimeMode }}</strong>. Perubahan otomatis muncul di layar TV dalam &le;2 detik setelah disimpan.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        href="{{ route('home') }}"
                        target="_blank"
                        rel="noopener"
                        class="min-h-10 px-3.5 inline-flex items-center gap-1.5 text-xs font-bold rounded-[var(--radius-md)] border border-[var(--color-info-fg)]/30 bg-[var(--color-surface)] text-[var(--color-info-fg)] hover:bg-[var(--color-surface-subtle)]"
                    >
                        <x-ui.icon name="tv" class="w-4 h-4" />
                        <span>Lihat Hasil di /</span>
                    </a>
                </div>
            </div>

            {{-- Accessible Select synced with Theme Cards --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                <div class="lg:col-span-5 space-y-1.5">
                    <label for="theme_select" class="block text-[15px] font-bold text-[var(--color-ink-primary)]">Tema Warna Layar TV</label>
                    <select
                        id="theme_select"
                        name="theme"
                        x-model="theme"
                        class="w-full min-h-11 px-3 py-2 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)] text-[var(--color-ink-primary)] font-medium"
                    >
                        @foreach (\App\Models\DisplaySetting::THEMES as $themeKey)
                            <option value="{{ $themeKey }}" @selected($activeTheme === $themeKey)>
                                {{ __('masjid.display_themes.'.$themeKey) }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-xs text-[var(--color-ink-muted)]">Pilih dari daftar atau klik langsung salah satu kartu tema di bawah, lalu klik <strong>Simpan &amp; Terapkan Tema</strong>.</p>
                </div>

                {{-- Explicit 3-option Time Mode selector --}}
                <div class="lg:col-span-7 space-y-1.5">
                    <span class="block text-[15px] font-bold text-[var(--color-ink-primary)]">Mode Siang / Malam Layar TV</span>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        @foreach ([
                            'auto' => ['label' => 'Mode siang/malam otomatis', 'short' => 'Otomatis', 'desc' => 'Terang setelah Syuruq, malam cerah nyaman setelah Maghrib.'],
                            'day' => ['label' => 'Selalu Siang (Terang)', 'short' => 'Selalu Siang', 'desc' => 'Palet cerah kontras tinggi sepanjang hari.'],
                            'night' => ['label' => 'Selalu Malam (Cerah Nyaman)', 'short' => 'Selalu Malam', 'desc' => 'Palet senja cerah & hidup, nyaman di mata sepanjang hari.'],
                        ] as $tmKey => $tmInfo)
                            <label
                                @click="timeMode = '{{ $tmKey }}'"
                                :class="timeMode === '{{ $tmKey }}' ? 'border-[var(--color-brand-primary)] ring-2 ring-[var(--color-brand-primary)]/20 bg-[var(--color-info-bg)]/50' : 'border-[var(--color-border-subtle)] bg-[var(--color-surface)] hover:border-[var(--color-border-strong)]'"
                                class="p-3 rounded-[var(--radius-md)] border cursor-pointer transition space-y-1"
                            >
                                <span class="flex items-center gap-2">
                                    <input
                                        type="radio"
                                        name="time_mode"
                                        value="{{ $tmKey }}"
                                        x-model="timeMode"
                                        class="w-4 h-4 accent-[var(--color-brand-primary)]"
                                    >
                                    <span class="font-bold text-sm text-[var(--color-ink-primary)]">{{ $tmInfo['label'] }}</span>
                                </span>
                                <span class="block text-xs text-[var(--color-ink-muted)] pl-6 leading-snug">{{ $tmInfo['desc'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Visual Theme Swatch Cards (Both Day & Night Palettes) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-1">
                @foreach ($themeSwatches as $tKey => $swatch)
                    <button
                        type="button"
                        @click="theme = '{{ $tKey }}'"
                        :class="theme === '{{ $tKey }}' ? 'border-[var(--color-brand-primary)] ring-2 ring-[var(--color-brand-primary)]/25 bg-[var(--color-surface-subtle)]/60' : 'border-[var(--color-border-subtle)] bg-[var(--color-surface)] hover:border-[var(--color-border-strong)]'"
                        class="text-left p-3.5 rounded-[var(--radius-md)] border transition space-y-2.5 cursor-pointer"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-bold text-sm text-[var(--color-ink-primary)]">{{ $swatch['title'] }}</p>
                            <span
                                x-show="theme === '{{ $tKey }}'"
                                x-cloak
                                class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-[var(--color-brand-primary)] text-white"
                            >Dipilih</span>
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center gap-1.5">
                                <span class="text-[11px] font-bold text-[var(--color-ink-muted)] w-11 shrink-0">Siang</span>
                                <div class="flex gap-1 flex-1">
                                    @foreach ($swatch['day'] as $sIdx => $hex)
                                        <span
                                            class="h-4 flex-1 rounded border border-black/15"
                                            style="background-color: {{ $hex }}"
                                            title="{{ ($swatchRoleLabels[$sIdx] ?? 'Warna').' (Siang): '.$hex }}"
                                        ></span>
                                    @endforeach
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="text-[11px] font-bold text-[var(--color-ink-muted)] w-11 shrink-0">Malam</span>
                                <div class="flex gap-1 flex-1">
                                    @foreach ($swatch['night'] as $sIdx => $hex)
                                        <span
                                            class="h-4 flex-1 rounded border border-black/15"
                                            style="background-color: {{ $hex }}"
                                            title="{{ ($swatchRoleLabels[$sIdx] ?? 'Warna').' (Malam): '.$hex }}"
                                        ></span>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <p class="text-xs text-[var(--color-ink-muted)]">{{ $swatch['sub'] }}</p>
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <p class="text-sm font-medium text-[var(--color-ink-secondary)]">
                    <span x-show="hasChanges" x-cloak class="text-[var(--color-warning-fg)] font-bold">Ada perubahan tema/mode yang belum disimpan.</span>
                    <span x-show="!hasChanges">Tema &amp; mode waktu sudah sinkron dengan layar TV utama.</span>
                </p>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">
                        Coba di Pratinjau TV
                    </x-ui.button>
                    <x-ui.button type="submit" icon="check">
                        Simpan &amp; Terapkan Tema ke Layar TV
                    </x-ui.button>
                </div>
            </div>
        </x-admin.form-section>
    </form>

    {{-- Section 2: Slide Duration, Language, Ticker Speed & Display Options --}}
    <form method="POST" action="{{ route('admin.display.settings.update') }}" class="space-y-6" x-data="{ speed: {{ (int) $settings['ticker_speed_px_per_sec'] }} }">
        @csrf
        @method('PUT')
        <input type="hidden" name="theme" value="{{ $activeTheme }}">
        <input type="hidden" name="time_mode" value="{{ $activeTimeMode }}">

        <x-admin.form-section title="Pengaturan Layar, Transisi & Kecepatan Teks Berjalan" description="Atur durasi baku setiap slide, bahasa layar TV, kecepatan gulir teks berjalan, dan perilaku kiosk.">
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
                            <button type="button" @click="speed = 35" :class="speed <= 45 ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] border-[var(--color-border-strong)]'" class="px-3 py-1 text-xs font-bold rounded border cursor-pointer">Lambat (35)</button>
                            <button type="button" @click="speed = 60" :class="speed > 45 && speed <= 80 ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] border-[var(--color-border-strong)]'" class="px-3 py-1 text-xs font-bold rounded border cursor-pointer">Sedang (60)</button>
                            <button type="button" @click="speed = 100" :class="speed > 80 ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] border-[var(--color-border-strong)]'" class="px-3 py-1 text-xs font-bold rounded border cursor-pointer">Cepat (100)</button>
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
                <x-ui.select name="ticker_separator" label="Pemisah Antar Pesan Teks Berjalan" :value="$settings['ticker_separator'] ?? '|'" :options="['|' => 'Garis Tegak ( | ) — Disarankan', '•' => 'Titik ( • )', '✦' => 'Bintang ( ✦ )', '—' => 'Garis Panjang ( — )']" required />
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
                    <input type="checkbox" name="friday_show_next_week" value="1" @checked($settings['friday_show_next_week']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Tampilkan slide terpisah untuk Jumat pekan berikutnya</span>
                </label>
                <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="hide_cursor_kiosk" value="1" @checked($settings['hide_cursor_kiosk']) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Sembunyikan kursor mouse pada mode TV kiosk</span>
                </label>
            </div>
        </x-admin.form-section>

        <x-admin.form-section title="Foto Strip Kubah, Widget Kolom Kiri & Cuaca Live" description="Atur foto pada bingkai kubah melengkung (kolom 3), widget saldo kas, daftar kutipan ayat/hadits bergantian, 4 poin adab masjid, dan cuaca live (refresh otomatis tiap 5 menit).">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.select
                    name="arch_image_media_id"
                    label="Foto Strip Kubah Melengkung (Kolom 3)"
                    placeholder="-- Gunakan galeri foto masjid bawaan (geser panorama otomatis) --"
                    :value="$settings['arch_image_media_id'] ?? ''"
                    :options="($archImages ?? collect())->pluck('title', 'id')->all()"
                    help="Biarkan kosong agar foto bawaan di folder aset (Masjid Lama & Taman Masjid) tampil bergantian dengan animasi panorama geser otomatis. Jika memilih 1 foto kustom dari Pustaka Media, foto tersebut tetap menyapu kiri–kanan secara halus."
                />

                <div class="flex items-end pb-1">
                    <input type="hidden" name="show_cash_widget" value="0">
                    <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                        <input type="checkbox" name="show_cash_widget" value="1" @checked($settings['show_cash_widget'] ?? true) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                        <span class="font-bold text-[15px]">Tampilkan kartu Saldo Kas Masjid di kolom kiri</span>
                    </label>
                </div>
            </div>

            {{-- Dynamic Rotating Quotes Editor --}}
            <div
                x-data="{
                    quotes: @js(array_values($leftQuotes)),
                    addQuote() {
                        if (this.quotes.length < 10) {
                            this.quotes.push({ text: '', source: '' });
                        }
                    },
                    removeQuote(idx) {
                        if (this.quotes.length > 1) {
                            this.quotes.splice(idx, 1);
                        }
                    }
                }"
                class="pt-3 border-t border-[var(--color-border-subtle)] space-y-3"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-[15px] font-bold text-[var(--color-ink-primary)]">Kutipan Ayat / Hadits Bergantian (Mini-Slide Kolom Kiri)</p>
                        <p class="text-xs text-[var(--color-ink-muted)]">Kutipan akan berganti otomatis dengan animasi melayang halus (maks. 10 kutipan).</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <label for="quote_rotation_seconds" class="text-xs font-bold text-[var(--color-ink-secondary)]">Ganti tiap (detik):</label>
                        <input
                            id="quote_rotation_seconds"
                            name="quote_rotation_seconds"
                            type="number"
                            min="8"
                            max="60"
                            value="{{ (int) ($settings['quote_rotation_seconds'] ?? 15) }}"
                            class="w-20 min-h-10 px-2.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)] font-bold tabular-nums text-sm"
                        >
                        <button
                            type="button"
                            @click="addQuote()"
                            :disabled="quotes.length >= 10"
                            class="min-h-10 px-3 text-xs font-bold rounded-[var(--radius-md)] border border-[var(--color-brand-primary)] text-[var(--color-brand-primary)] hover:bg-[var(--color-surface-subtle)] disabled:opacity-40 cursor-pointer"
                        >+ Tambah Kutipan</button>
                    </div>
                </div>

                <div class="space-y-2.5">
                    <template x-for="(q, idx) in quotes" :key="idx">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 p-3 rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-surface-subtle)]/40 items-end">
                            <div class="md:col-span-7 flex flex-col gap-1">
                                <label :for="'quote_text_' + idx" class="text-xs font-bold text-[var(--color-ink-secondary)]" x-text="'Isi Kutipan #' + (idx + 1)"></label>
                                <input
                                    :id="'quote_text_' + idx"
                                    :name="'left_quotes[' + idx + '][text]'"
                                    type="text"
                                    maxlength="260"
                                    x-model="q.text"
                                    placeholder="Tulis kutipan ayat Al-Qur'an atau hadits..."
                                    class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)] text-sm"
                                >
                            </div>
                            <div class="md:col-span-4 flex flex-col gap-1">
                                <label :for="'quote_source_' + idx" class="text-xs font-bold text-[var(--color-ink-secondary)]">Sumber (mis. QS. Ar-Ra’d: 28)</label>
                                <input
                                    :id="'quote_source_' + idx"
                                    :name="'left_quotes[' + idx + '][source]'"
                                    type="text"
                                    maxlength="80"
                                    x-model="q.source"
                                    placeholder="QS. ... / HR. ..."
                                    class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)] text-sm"
                                >
                            </div>
                            <div class="md:col-span-1 flex justify-end">
                                <button
                                    type="button"
                                    @click="removeQuote(idx)"
                                    :disabled="quotes.length <= 1"
                                    title="Hapus kutipan"
                                    class="min-h-10 px-3 text-xs font-bold rounded-[var(--radius-md)] border border-[var(--color-danger-fg)]/40 text-[var(--color-danger-fg)] hover:bg-[var(--color-danger-bg)] disabled:opacity-30 cursor-pointer"
                                >Hapus</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="pt-3 border-t border-[var(--color-border-subtle)] space-y-2">
                <p class="text-[15px] font-bold text-[var(--color-ink-primary)]">4 Poin Adab Masjid (Bawah Hitung Mundur)</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    @for ($i = 0; $i < 4; $i++)
                        <x-ui.input :name="'adab_items['.$i.']'" :label="'Adab #'.($i + 1)" maxlength="40" :value="$adabItems[$i] ?? ''" />
                    @endfor
                </div>
            </div>

            <div class="pt-3 border-t border-[var(--color-border-subtle)] grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
                <div class="flex items-center pt-2">
                    <input type="hidden" name="weather_enabled" value="0">
                    <label class="flex items-center gap-3 min-h-11 cursor-pointer">
                        <input type="checkbox" name="weather_enabled" value="1" @checked($settings['weather_enabled'] ?? true) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                        <span class="font-bold text-[15px]">Aktifkan Cuaca Live (Update tiap 5 menit)</span>
                    </label>
                </div>

                <x-ui.select
                    name="weather_provider"
                    label="Sumber Data Cuaca"
                    :value="$settings['weather_provider'] ?? 'auto'"
                    :options="[
                        'auto' => 'Otomatis (BMKG jika kode adm4 diisi → fallback Open-Meteo)',
                        'bmkg' => 'BMKG (API Publik Resmi)',
                        'open_meteo' => 'Open-Meteo (Koordinat Masjid)',
                    ]"
                />

                <x-ui.input
                    name="weather_bmkg_adm4"
                    label="Kode Wilayah BMKG (adm4, opsional)"
                    maxlength="32"
                    placeholder="Contoh: 34.02.08.2003"
                    :value="$settings['weather_bmkg_adm4'] ?? ''"
                    help="Kode desa/kelurahan BMKG (format xx.xx.xx.xxxx). Kosongkan untuk memakai koordinat masjid via Open-Meteo."
                />
            </div>

            <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button type="submit">Simpan Pengaturan Tampilan</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>

    {{-- Section 3: Running Text Messages --}}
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
                                <button type="submit" @disabled($idx === 0) title="Geser naik" class="min-w-9 min-h-9 rounded border border-[var(--color-border-strong)] bg-[var(--color-surface)] disabled:opacity-35 hover:bg-[var(--color-surface-subtle)] font-bold cursor-pointer">↑</button>
                            </form>
                            <form method="POST" action="{{ route('admin.display.running-texts.reorder', $rt) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <button type="submit" @disabled($idx === $rtTotal - 1) title="Geser turun" class="min-w-9 min-h-9 rounded border border-[var(--color-border-strong)] bg-[var(--color-surface)] disabled:opacity-35 hover:bg-[var(--color-surface-subtle)] font-bold cursor-pointer">↓</button>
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
                            <form
                                method="POST"
                                action="{{ route('admin.display.running-texts.destroy', $rt) }}"
                                data-confirm-title="Hapus Pesan Teks Berjalan?"
                                data-confirm-message="Hapus pesan teks berjalan ini dari layar TV?"
                                data-confirm-button="Ya, Hapus"
                                data-confirm-tone="danger"
                            >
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

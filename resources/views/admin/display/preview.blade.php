@extends('layouts.admin')

@section('title', __('masjid.nav.display_preview'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.display_preview')"
        description="Simulasikan tampilan 16:9 layar TV beserta seluruh tema warna, mode siang/malam, 6 slide utama, dan mode ibadah tanpa memengaruhi TV aktif di masjid."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.display.settings.edit')">Tema &amp; Pengaturan</x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.display.playlist.index')">Atur Slide</x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.display.index')">Status Layar</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    @php
        $slides = $initialSnapshot['playlist'] ?? [];
        $sep = $initialSnapshot['display_settings']['ticker_separator'] ?? '•';
        $activeTheme = $initialSnapshot['display_settings']['theme'] ?? 'navy';
        $iqamahMinutes = $initialSnapshot['prayer_schedule']['rules']['iqamah_minutes'] ?? [];

        $previewPalettes = [
            'navy' => [
                'day' => ['canvas' => '#EDF2F8', 'surface' => '#FFFFFF', 'subtle' => '#E1EAF4', 'header' => '#153156', 'headerInk' => '#FFFFFF', 'headerSub' => '#D1DFF2', 'headerAccent' => '#FFD046', 'ink' => '#0F2340', 'inkSub' => '#334E6E', 'brand' => '#16579C', 'brandOn' => '#FFFFFF', 'hl' => '#F5B800', 'onHl' => '#0E2240', 'border' => '#C9D7E8', 'ticker' => '#B5432F', 'tickerInk' => '#FFFFFF', 'tickerBorder' => '#F5B800', 'passedBg' => '#E4EBF3', 'passedInk' => '#4E637D', 'ok' => '#0E7A4D', 'err' => '#B82925'],
                'night' => ['canvas' => '#12243D', 'surface' => '#1B3457', 'subtle' => '#24436E', 'header' => '#0E1E34', 'headerInk' => '#FFFFFF', 'headerSub' => '#C9D8EE', 'headerAccent' => '#FFD046', 'ink' => '#F5F8FC', 'inkSub' => '#C9D9EE', 'brand' => '#6BC0F7', 'brandOn' => '#0E1E34', 'hl' => '#F5B800', 'onHl' => '#0E1E34', 'border' => '#2A4B76', 'ticker' => '#9E3424', 'tickerInk' => '#FFFFFF', 'tickerBorder' => '#F5B800', 'passedBg' => '#0E1D33', 'passedInk' => '#8FA7C7', 'ok' => '#6CE5B0', 'err' => '#FF968F'],
            ],
            'paper' => [
                'day' => ['canvas' => '#FBF7EE', 'surface' => '#FFFFFF', 'subtle' => '#F2EBD9', 'header' => '#0F5E5E', 'headerInk' => '#FFFFFF', 'headerSub' => '#D2ECEB', 'headerAccent' => '#FFD88A', 'ink' => '#1F2A2E', 'inkSub' => '#47555A', 'brand' => '#B84A24', 'brandOn' => '#FFFFFF', 'hl' => '#0F6B6B', 'onHl' => '#FFFFFF', 'border' => '#DDD4C0', 'ticker' => '#0B4F4F', 'tickerInk' => '#FFFDF8', 'tickerBorder' => '#E08956', 'passedBg' => '#EFEAE0', 'passedInk' => '#5A6569', 'ok' => '#0F7549', 'err' => '#B82925'],
                'night' => ['canvas' => '#112527', 'surface' => '#183538', 'subtle' => '#22484C', 'header' => '#0C1D1F', 'headerInk' => '#FAF6EE', 'headerSub' => '#BCD8D9', 'headerAccent' => '#F7B277', 'ink' => '#FAF6EE', 'inkSub' => '#C5DCDE', 'brand' => '#F2A46D', 'brandOn' => '#112527', 'hl' => '#F0A84B', 'onHl' => '#112527', 'border' => '#264C50', 'ticker' => '#8F3D22', 'tickerInk' => '#FFFDF8', 'tickerBorder' => '#F0A84B', 'passedBg' => '#0E2022', 'passedInk' => '#8BAFB2', 'ok' => '#6CE5B0', 'err' => '#FF968F'],
            ],
            'nusantara' => [
                'day' => ['canvas' => '#F1EFE4', 'surface' => '#FFFFFF', 'subtle' => '#E6E3D3', 'header' => '#2F5D50', 'headerInk' => '#FFFFFF', 'headerSub' => '#D5E6DF', 'headerAccent' => '#F8C967', 'ink' => '#1B2E28', 'inkSub' => '#415951', 'brand' => '#8C3B2E', 'brandOn' => '#FFFFFF', 'hl' => '#EBA53A', 'onHl' => '#1B2E28', 'border' => '#D4D0BE', 'ticker' => '#6E2C22', 'tickerInk' => '#FFFDF7', 'tickerBorder' => '#EBA53A', 'passedBg' => '#E5E3D7', 'passedInk' => '#566B63', 'ok' => '#1B6B46', 'err' => '#A62626'],
                'night' => ['canvas' => '#1A2B25', 'surface' => '#233A32', 'subtle' => '#2E4A40', 'header' => '#14231E', 'headerInk' => '#F7F5EC', 'headerSub' => '#C6D9D1', 'headerAccent' => '#F5C065', 'ink' => '#F7F5EC', 'inkSub' => '#C9DBD4', 'brand' => '#F2BA63', 'brandOn' => '#1A2B25', 'hl' => '#EBA53A', 'onHl' => '#1A2B25', 'border' => '#325247', 'ticker' => '#6E2C22', 'tickerInk' => '#FFFDF7', 'tickerBorder' => '#EBA53A', 'passedBg' => '#15241F', 'passedInk' => '#90A89F', 'ok' => '#6CE5B0', 'err' => '#FF968F'],
            ],
            'walnut' => [
                'day' => ['canvas' => '#F5EFE6', 'surface' => '#FFFFFF', 'subtle' => '#EBE1D2', 'header' => '#3A2A22', 'headerInk' => '#FFF8EE', 'headerSub' => '#E0CBB4', 'headerAccent' => '#F6B94D', 'ink' => '#2B201A', 'inkSub' => '#544237', 'brand' => '#1D6F66', 'brandOn' => '#FFFFFF', 'hl' => '#F0A93B', 'onHl' => '#2A201B', 'border' => '#DDD0BE', 'ticker' => '#3F4A2E', 'tickerInk' => '#FFF8EE', 'tickerBorder' => '#F0A93B', 'passedBg' => '#EAE2D6', 'passedInk' => '#645449', 'ok' => '#1B6B46', 'err' => '#B32824'],
                'night' => ['canvas' => '#2A201B', 'surface' => '#3A2D26', 'subtle' => '#493930', 'header' => '#221915', 'headerInk' => '#FFF6E9', 'headerSub' => '#D9C7B0', 'headerAccent' => '#F5B74C', 'ink' => '#FFF6E9', 'inkSub' => '#DECDB8', 'brand' => '#73C2B6', 'brandOn' => '#221915', 'hl' => '#F0A93B', 'onHl' => '#221915', 'border' => '#524036', 'ticker' => '#3F4A2E', 'tickerInk' => '#FFF6E9', 'tickerBorder' => '#F0A93B', 'passedBg' => '#221915', 'passedInk' => '#A6927C', 'ok' => '#6CE5B0', 'err' => '#FF968F'],
            ],
        ];

        $prayerAccentHex = [
            'imsak' => '#5C6BC0',
            'subuh' => '#2563EB',
            'syuruq' => '#EA580C',
            'dzuhur' => '#CA8A04',
            'ashar' => '#D97706',
            'maghrib' => '#C83232',
            'isya' => '#3730A3',
        ];
    @endphp

    <div
        x-data="{
            simMode: 'LIVE',
            slideIndex: 0,
            simTheme: '{{ $activeTheme }}',
            simTimeMode: 'day',
            palettes: @js($previewPalettes),
            get p() {
                return (this.palettes[this.simTheme] || this.palettes.navy)[this.simTimeMode];
            }
        }"
        class="space-y-5"
    >
        <div class="admin-card space-y-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="font-bold text-[15px] text-[var(--color-ink-primary)]">Simulasi Mode:</span>
                @foreach (['LIVE' => 'Kondisi Aktual', 'NORMAL' => 'Normal', 'PRE_ADHAN' => 'Pra-Adzan', 'ADHAN' => 'Adzan', 'IQAMAH' => 'Iqamah', 'SALAH_DIM' => 'Mode Redup Sholat', 'JUMUAH_KHUTBAH' => 'Khutbah Jumat'] as $modeKey => $modeLabel)
                    <button
                        type="button"
                        @click="simMode = '{{ $modeKey }}'"
                        :class="simMode === '{{ $modeKey }}' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                        class="min-h-10 px-3.5 py-1.5 text-sm font-bold rounded-[var(--radius-md)] border"
                    >
                        {{ $modeLabel }}
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-[var(--color-border-subtle)]">
                <span class="font-bold text-sm text-[var(--color-ink-primary)]">Pratinjau Tema:</span>
                @foreach (['navy' => 'Papan Stasiun', 'paper' => 'Kertas Pengumuman', 'nusantara' => 'Keramik Nusantara', 'walnut' => 'Kayu & Lampu'] as $tKey => $tLabel)
                    <button
                        type="button"
                        @click="simTheme = '{{ $tKey }}'"
                        :class="simTheme === '{{ $tKey }}' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                        class="min-h-9 px-3 py-1 text-xs font-bold rounded-[var(--radius-md)] border"
                    >
                        {{ $tLabel }}
                    </button>
                @endforeach

                <span class="ml-auto font-bold text-sm text-[var(--color-ink-primary)]">Waktu:</span>
                <button
                    type="button"
                    @click="simTimeMode = 'day'"
                    :class="simTimeMode === 'day' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                    class="min-h-9 px-3 py-1 text-xs font-bold rounded-[var(--radius-md)] border"
                >
                    Siang (Terang)
                </button>
                <button
                    type="button"
                    @click="simTimeMode = 'night'"
                    :class="simTimeMode === 'night' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                    class="min-h-9 px-3 py-1 text-xs font-bold rounded-[var(--radius-md)] border"
                >
                    Malam (Redup)
                </button>
            </div>
        </div>

        {{-- 16:9 Scaled Non-Live TV Preview Frame --}}
        <div class="w-full max-w-6xl mx-auto rounded-[var(--radius-panel)] border-2 p-3 shadow-sm transition-colors" :style="`background-color: ${p.canvas}; border-color: ${p.border}`">
            <div class="relative w-full aspect-video rounded-[var(--radius-lg)] overflow-hidden flex flex-col justify-between p-3 gap-2.5 transition-colors" :style="`background-color: ${p.canvas}; color: ${p.ink}`">
                {{-- Simulated worship overlays --}}
                <div x-show="simMode === 'PRE_ADHAN'" x-cloak class="absolute inset-0 z-20 flex flex-col items-center justify-center text-center p-8 gap-3" :style="`background-color: ${p.surface}; color: ${p.ink}`">
                    <p class="text-xl sm:text-2xl font-bold" :style="`color: ${p.brand}`">Persiapan Sholat Berjamaah</p>
                    <p class="text-3xl sm:text-5xl font-bold">Waktu sholat Maghrib sebentar lagi</p>
                    <p class="text-4xl sm:text-6xl font-bold tabular-nums" :style="`color: ${p.brand}`">09:42</p>
                </div>

                <div x-show="simMode === 'ADHAN'" x-cloak class="absolute inset-0 z-20 flex flex-col items-center justify-center text-center p-8 gap-4" :style="`background-color: ${p.surface}; color: ${p.ink}`">
                    <p class="text-2xl font-bold" :style="`color: ${p.brand}`">Telah Masuk Waktu Sholat</p>
                    <p class="text-4xl sm:text-6xl font-bold">Waktu Adzan Maghrib</p>
                </div>

                <div x-show="simMode === 'IQAMAH'" x-cloak class="absolute inset-0 z-20 flex flex-col items-center justify-center text-center p-8 gap-4" :style="`background-color: ${p.surface}; color: ${p.ink}`">
                    <p class="text-2xl font-bold" :style="`color: ${p.brand}`">Menuju Iqamah — Maghrib</p>
                    <p class="text-6xl sm:text-8xl font-bold tabular-nums" :style="`color: ${p.brand}`">05:45</p>
                    <p class="text-xl sm:text-3xl font-bold max-w-2xl" :style="`color: ${p.inkSub}`">{{ __('masjid.prayers.iqamah_instruction') }}</p>
                </div>

                <div x-show="simMode === 'SALAH_DIM'" x-cloak class="absolute inset-0 z-20 bg-[#050A10] text-[#263B52] flex flex-col items-center justify-center text-center p-8">
                    <p class="text-lg font-bold">Mode Redup Sholat (#050A10 — Layar Gelap &amp; Senyap)</p>
                </div>

                <div x-show="simMode === 'JUMUAH_KHUTBAH'" x-cloak class="absolute inset-0 z-20 flex flex-col items-center justify-center text-center p-8 gap-4" :style="`background-color: ${p.surface}; color: ${p.ink}`">
                    <p class="text-2xl font-bold" :style="`color: ${p.brand}`">Khutbah Jumat Sedang Berlangsung</p>
                    <p class="text-3xl sm:text-5xl font-bold max-w-3xl" :style="`color: ${p.inkSub}`">{{ __('masjid.prayers.khutbah_instruction') }}</p>
                </div>

                {{-- 1. Header Bar --}}
                <div class="grid grid-cols-12 items-center gap-3 rounded-[var(--radius-md)] px-4 py-2 shrink-0 border-b-2" :style="`background-color: ${p.header}; color: ${p.headerInk}; border-color: ${p.hl}`">
                    <div class="col-span-3 font-bold text-3xl sm:text-4xl tabular-nums">
                        {{ now($mosque->timezone)->format('H:i') }}
                    </div>
                    <div class="col-span-6 text-center min-w-0">
                        <p class="font-bold text-base sm:text-xl truncate">{{ $initialSnapshot['mosque']['name'] }}</p>
                        <p class="text-xs sm:text-sm truncate" :style="`color: ${p.headerSub}`">{{ $initialSnapshot['mosque']['short_address'] }}</p>
                    </div>
                    <div class="col-span-3 text-right min-w-0">
                        <p class="text-sm sm:text-base font-bold truncate">{{ $initialSnapshot['calendar']['gregorian_date'] }}</p>
                        @if (! empty($initialSnapshot['calendar']['hijri_date']))
                            <p class="text-xs sm:text-sm font-bold truncate" :style="`color: ${p.headerAccent}`">{{ $initialSnapshot['calendar']['hijri_date'] }}</p>
                        @endif
                    </div>
                </div>

                {{-- 2. Slide Stage --}}
                <div class="flex-1 min-h-0 rounded-[var(--radius-md)] border p-4 flex flex-col justify-between overflow-hidden" :style="`background-color: ${p.surface}; border-color: ${p.border}`">
                    @if (count($slides) > 0)
                        <div class="flex-1 min-h-0 overflow-hidden">
                            @foreach ($slides as $idx => $slide)
                                @php $d = $slide['data'] ?? []; @endphp
                                <div x-show="slideIndex === {{ $idx }}" class="h-full flex flex-col justify-between gap-2 overflow-hidden">
                                    <div class="flex items-center justify-between gap-2 shrink-0">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border" :style="`background-color: ${p.subtle}; color: ${p.brand}; border-color: ${p.border}`">
                                            {{ \Illuminate\Support\Facades\Lang::has('masjid.slide_types.'.$slide['type']) ? __('masjid.slide_types.'.$slide['type']) : $slide['type'] }}
                                        </span>
                                        <span class="text-xs font-bold" :style="`color: ${p.inkSub}`">Durasi {{ $slide['duration_seconds'] ?? 25 }}d</span>
                                    </div>

                                    @if ($slide['type'] === 'friday_schedule')
                                        <div class="flex-1 min-h-0 flex flex-col justify-center gap-2">
                                            <h3 class="text-lg sm:text-2xl font-bold">{{ $slide['title'] }}</h3>
                                            <p class="text-sm font-bold" :style="`color: ${p.brand}`">{{ \Carbon\CarbonImmutable::parse($d['friday_date'])->translatedFormat('l, d F Y') }}</p>
                                            <div class="grid grid-cols-2 gap-3">
                                                <div class="p-3 rounded-lg border-2" :style="`background-color: ${p.subtle}; border-color: ${p.brand}`">
                                                    <p class="text-xs font-bold" :style="`color: ${p.brand}`">Imam &amp; Khatib</p>
                                                    <p class="text-sm sm:text-lg font-bold">{{ $d['khatib_name'] ?? '-' }}</p>
                                                </div>
                                                <div class="p-3 rounded-lg border" :style="`background-color: ${p.subtle}; border-color: ${p.border}`">
                                                    <p class="text-xs font-bold" :style="`color: ${p.inkSub}`">Muadzin</p>
                                                    <p class="text-sm sm:text-lg font-bold">{{ $d['muadzin_name'] ?? '-' }}</p>
                                                </div>
                                            </div>
                                        </div>
                                    @elseif ($slide['type'] === 'finance_summary')
                                        <div class="flex-1 min-h-0 flex flex-col gap-2 overflow-hidden">
                                            <div class="flex items-center justify-between gap-2">
                                                <h3 class="text-base sm:text-xl font-bold">{{ $slide['title'] }} — {{ $d['period_label'] ?? '' }}</h3>
                                                <span class="text-xs sm:text-sm font-bold px-2.5 py-1 rounded tabular-nums" :style="`background-color: ${p.brand}; color: ${p.brandOn}`">Saldo: {{ $d['closing_balance'] ?? '-' }}</span>
                                            </div>
                                            <div class="grid grid-cols-2 gap-3 flex-1 min-h-0 overflow-hidden text-xs">
                                                <div class="rounded border p-2 flex flex-col justify-between overflow-hidden" :style="`background-color: ${p.subtle}; border-color: ${p.border}`">
                                                    <p class="font-bold mb-1" :style="`color: ${p.ok}`">Pemasukan (5 Terbaru)</p>
                                                    <div class="space-y-1 flex-1 overflow-hidden">
                                                        @foreach (array_slice($d['income_entries'] ?? [], 0, 5) as $row)
                                                            <div class="flex justify-between gap-2 border-b pb-0.5" :style="`border-color: ${p.border}`">
                                                                <span class="truncate" :style="`color: ${p.inkSub}`">{{ \Carbon\CarbonImmutable::parse($row['date'])->format('d/m') }} · {{ $row['description'] }}</span>
                                                                <span class="font-bold tabular-nums shrink-0" :style="`color: ${p.ok}`">{{ $row['formatted_amount'] }}</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    <div class="flex justify-between font-bold pt-1 border-t" :style="`border-color: ${p.border}; color: ${p.ok}`">
                                                        <span>Total Pemasukan</span>
                                                        <span class="tabular-nums">{{ $d['total_income'] ?? 'Rp 0' }}</span>
                                                    </div>
                                                </div>
                                                <div class="rounded border p-2 flex flex-col justify-between overflow-hidden" :style="`background-color: ${p.subtle}; border-color: ${p.border}`">
                                                    <p class="font-bold mb-1" :style="`color: ${p.err}`">Pengeluaran (5 Terbaru)</p>
                                                    <div class="space-y-1 flex-1 overflow-hidden">
                                                        @foreach (array_slice($d['expense_entries'] ?? [], 0, 5) as $row)
                                                            <div class="flex justify-between gap-2 border-b pb-0.5" :style="`border-color: ${p.border}`">
                                                                <span class="truncate" :style="`color: ${p.inkSub}`">{{ \Carbon\CarbonImmutable::parse($row['date'])->format('d/m') }} · {{ $row['description'] }}</span>
                                                                <span class="font-bold tabular-nums shrink-0" :style="`color: ${p.err}`">{{ $row['formatted_amount'] }}</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    <div class="flex justify-between font-bold pt-1 border-t" :style="`border-color: ${p.border}; color: ${p.err}`">
                                                        <span>Total Pengeluaran</span>
                                                        <span class="tabular-nums">{{ $d['total_expense'] ?? 'Rp 0' }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @elseif (in_array($slide['type'], ['kultum_malam_ahad', 'kultum_jumat_pagi'], true))
                                        <div class="flex-1 min-h-0 flex flex-col gap-2 overflow-hidden">
                                            <h3 class="text-base sm:text-xl font-bold">{{ $slide['title'] }}</h3>
                                            <div class="space-y-1 text-xs sm:text-sm overflow-hidden">
                                                @foreach (array_slice($d['schedules'] ?? [], 0, 5) as $row)
                                                    <div class="flex items-center justify-between gap-3 px-3 py-1.5 rounded border" :style="`background-color: ${p.subtle}; border-color: ${p.border}`">
                                                        <span class="font-bold whitespace-nowrap" :style="`color: ${p.brand}`">{{ \Carbon\CarbonImmutable::parse($row['date'])->translatedFormat('d M Y') }}</span>
                                                        <span class="font-bold truncate">{{ $row['speaker_name'] }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @elseif ($slide['type'] === 'phbi_countdown')
                                        <div class="flex-1 min-h-0 flex flex-col items-center justify-center text-center gap-1">
                                            <p class="text-xs font-bold" :style="`color: ${p.brand}`">Peringatan Hari Besar Islam</p>
                                            <h3 class="text-xl sm:text-3xl font-bold">{{ $slide['title'] }}</h3>
                                            <p class="text-2xl sm:text-4xl font-bold tabular-nums" :style="`color: ${p.brand}`">
                                                {{ ! empty($d['is_today']) ? 'Hari Ini' : ($d['days_remaining'] ?? 0).' Hari Lagi' }}
                                            </p>
                                            <p class="text-xs sm:text-sm" :style="`color: ${p.inkSub}`">{{ \Carbon\CarbonImmutable::parse($d['event_date'])->translatedFormat('d F Y') }} {{ ! empty($d['hijri_reference']) ? '· '.$d['hijri_reference'] : '' }}</p>
                                        </div>
                                    @elseif ($slide['type'] === 'gallery' && ! empty($d['media_url']))
                                        <div class="flex-1 min-h-0 flex flex-col items-center justify-center gap-1 overflow-hidden">
                                            <div class="h-full max-w-full aspect-video rounded overflow-hidden border flex items-center justify-center" :style="`background-color: ${p.canvas}; border-color: ${p.border}`">
                                                <img src="{{ $d['media_url'] }}" alt="{{ $slide['title'] }}" class="h-full w-full {{ ($d['crop_mode'] ?? 'contain') === 'cover' ? 'object-cover' : 'object-contain' }}">
                                            </div>
                                        </div>
                                    @else
                                        <div class="flex-1 min-h-0 flex flex-col justify-center gap-2">
                                            <h3 class="text-xl sm:text-2xl font-bold">{{ $slide['title'] }}</h3>
                                            @if (! empty($d['body']))
                                                <p class="text-sm sm:text-base" :style="`color: ${p.inkSub}`">{{ \Illuminate\Support\Str::limit(strip_tags((string) $d['body']), 200) }}</p>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-between pt-2 border-t shrink-0" :style="`border-color: ${p.border}`">
                            <span class="text-xs sm:text-sm font-bold" :style="`color: ${p.inkSub}`">
                                Slide <span x-text="slideIndex + 1"></span> / {{ count($slides) }}
                            </span>
                            <div class="flex gap-2">
                                <button type="button" @click="slideIndex = (slideIndex - 1 + {{ count($slides) }}) % {{ count($slides) }}" class="px-3 py-1 text-xs font-bold rounded border" :style="`background-color: ${p.subtle}; color: ${p.ink}; border-color: ${p.border}`">Sebelumnya</button>
                                <button type="button" @click="slideIndex = (slideIndex + 1) % {{ count($slides) }}" class="px-3 py-1 text-xs font-bold rounded" :style="`background-color: ${p.brand}; color: ${p.brandOn}`">Berikutnya</button>
                            </div>
                        </div>
                    @else
                        <div class="my-auto text-center space-y-2">
                            <p class="text-lg font-bold">{{ $initialSnapshot['mosque']['name'] }}</p>
                            <p class="text-sm" :style="`color: ${p.inkSub}`">Belum ada slide konten aktif.</p>
                        </div>
                    @endif
                </div>

                {{-- 3. Unified 7-Column Prayer Strip Preview --}}
                <div class="flex gap-1.5 shrink-0 items-stretch">
                    @foreach (['imsak', 'subuh', 'syuruq', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $pKey)
                        @php
                            $isNext = ($initialSnapshot['prayer_state']['next_prayer'] ?? null) === $pKey;
                            $timeVal = $initialSnapshot['prayer_schedule']['times'][$pKey] ?? '--:--';
                            $isObligatory = in_array($pKey, ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'], true);
                            $iqamahStr = null;
                            if ($isObligatory && is_string($timeVal) && preg_match('/^(\d{1,2}):(\d{2})/', $timeVal, $m)) {
                                $iqMin = (int) ($iqamahMinutes[$pKey] ?? 10);
                                $tot = (((int) $m[1]) * 60 + (int) $m[2] + $iqMin) % 1440;
                                $iqamahStr = sprintf('%02d:%02d', intdiv($tot, 60), $tot % 60);
                            }
                        @endphp
                        <div
                            class="relative flex flex-col items-center justify-center text-center py-2 px-1 rounded-lg border font-bold overflow-hidden"
                            style="flex: {{ $isNext ? '1.45' : '1' }} 1 0%"
                            :style="{{ $isNext ? '`background-color: ${p.hl}; border-color: ${p.header}; color: ${p.onHl}; border-width: 2px`' : '`background-color: ${p.surface}; border-color: ${p.border}; color: ${p.ink}`' }}"
                        >
                            @if ($isNext)
                                <span class="text-[9px] uppercase px-1.5 py-0.5 rounded-full mb-0.5" :style="`background-color: ${p.header}; color: ${p.headerAccent}`">Menuju</span>
                            @endif
                            <span class="text-[11px] sm:text-xs uppercase">{{ __('masjid.prayers.'.$pKey) }}</span>
                            <span class="text-base sm:text-xl tabular-nums leading-tight">{{ $timeVal ?? '--:--' }}</span>
                            @if ($iqamahStr)
                                <span class="text-[9px] sm:text-[10px] opacity-80 tabular-nums">Iqamah {{ $iqamahStr }}</span>
                            @endif
                            @if (! $isNext)
                                <span class="absolute bottom-0 left-1 right-1 h-1 rounded-t" style="background-color: {{ $prayerAccentHex[$pKey] }}"></span>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- 4. Running Text Preview --}}
                @if (($initialSnapshot['display_settings']['show_ticker'] ?? true) && ! empty($initialSnapshot['running_text']))
                    <div class="border-t-2 rounded-[var(--radius-sm)] px-4 py-1.5 text-xs sm:text-sm font-bold truncate shrink-0" :style="`background-color: ${p.ticker}; color: ${p.tickerInk}; border-color: ${p.tickerBorder}`">
                        {{ collect($initialSnapshot['running_text'])->pluck('text')->implode("   {$sep}   ") }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection

@extends('layouts.admin')

@section('title', __('masjid.nav.display_preview'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.display_preview')"
        description="Simulasikan tampilan 16:9 layar TV beserta mode ibadah tanpa memengaruhi TV yang sedang aktif di masjid."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.display.index')">Kembali ke Status Layar</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div x-data="{ simMode: 'LIVE', slideIndex: 0 }" class="space-y-5">
        <div class="admin-card flex flex-wrap items-center gap-3">
            <span class="font-bold text-[15px] text-[var(--color-ink-primary)]">Simulasi Mode:</span>
            @foreach (['LIVE' => 'Kondisi Aktual', 'NORMAL' => 'Normal', 'PRE_ADHAN' => 'Pra-Adzan', 'ADHAN' => 'Adzan', 'IQAMAH' => 'Iqamah', 'SALAH_DIM' => 'Mode Redup Sholat', 'JUMUAH_KHUTBAH' => 'Khutbah Jumat'] as $modeKey => $modeLabel)
                <button
                    type="button"
                    @click="simMode = '{{ $modeKey }}'"
                    :class="simMode === '{{ $modeKey }}' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]'"
                    class="min-h-11 px-4 py-2 text-sm font-bold rounded-[var(--radius-md)] border"
                >
                    {{ $modeLabel }}
                </button>
            @endforeach
        </div>

        {{-- 16:9 Scaled Non-Live TV Preview Frame (Cool Graphite & Matte Sky Steel) --}}
        <div class="w-full max-w-6xl mx-auto rounded-[var(--radius-panel)] border-2 border-[#2B3444] bg-[#0F1217] p-3 shadow-sm">
            <div class="relative w-full aspect-video rounded-[var(--radius-lg)] overflow-hidden bg-[#0F1217] text-[#F2F4F8] flex flex-col justify-between p-4 gap-3">
                {{-- Simulated worship overlays --}}
                <div x-show="simMode === 'PRE_ADHAN'" x-cloak class="absolute inset-0 z-20 bg-[#171C24] text-[#F2F4F8] flex flex-col items-center justify-center text-center p-8 gap-3">
                    <p class="text-xl sm:text-2xl font-bold text-[#74A5F5]">Persiapan Sholat Berjamaah</p>
                    <p class="text-3xl sm:text-5xl font-bold">Waktu sholat Maghrib sebentar lagi</p>
                    <p class="text-4xl sm:text-6xl font-bold tabular-nums text-[#74A5F5]">09:42</p>
                </div>

                <div x-show="simMode === 'ADHAN'" x-cloak class="absolute inset-0 z-20 bg-[#171C24] text-[#F2F4F8] flex flex-col items-center justify-center text-center p-8 gap-4">
                    <p class="text-2xl font-bold text-[#74A5F5]">Telah Masuk Waktu Sholat</p>
                    <p class="text-4xl sm:text-6xl font-bold">Waktu Adzan Maghrib</p>
                </div>

                <div x-show="simMode === 'IQAMAH'" x-cloak class="absolute inset-0 z-20 bg-[#171C24] text-[#F2F4F8] flex flex-col items-center justify-center text-center p-8 gap-4">
                    <p class="text-2xl font-bold text-[#74A5F5]">Menuju Iqamah — Maghrib</p>
                    <p class="text-6xl sm:text-8xl font-bold tabular-nums text-[#74A5F5]">05:45</p>
                    <p class="text-xl sm:text-3xl font-bold max-w-2xl text-[#9BA6B8]">{{ __('masjid.prayers.iqamah_instruction') }}</p>
                </div>

                <div x-show="simMode === 'SALAH_DIM'" x-cloak class="absolute inset-0 z-20 bg-[#05070A] text-[#2B3544] flex flex-col items-center justify-center text-center p-8">
                    <p class="text-lg font-bold">Mode Redup Sholat (#05070A — Layar Gelap & Senyap)</p>
                </div>

                <div x-show="simMode === 'JUMUAH_KHUTBAH'" x-cloak class="absolute inset-0 z-20 bg-[#171C24] text-[#F2F4F8] flex flex-col items-center justify-center text-center p-8 gap-4">
                    <p class="text-2xl font-bold text-[#74A5F5]">Khutbah Jumat Sedang Berlangsung</p>
                    <p class="text-3xl sm:text-5xl font-bold max-w-3xl text-[#9BA6B8]">{{ __('masjid.prayers.khutbah_instruction') }}</p>
                </div>

                {{-- Normal TV Preview Grid --}}
                <div class="flex items-center justify-between gap-4 bg-[#171C24] border border-[#2B3444] rounded-[var(--radius-md)] px-4 py-2.5">
                    <div class="min-w-0">
                        <p class="font-bold text-base sm:text-xl text-[#F2F4F8] truncate">{{ $initialSnapshot['mosque']['name'] }}</p>
                        <p class="text-xs sm:text-sm text-[#9BA6B8] truncate">{{ $initialSnapshot['mosque']['short_address'] }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="font-bold text-xl sm:text-3xl tabular-nums text-[#F2F4F8]">{{ now($mosque->timezone)->format('H:i:s') }}</p>
                        <p class="text-xs sm:text-sm font-bold text-[#74A5F5]">
                            {{ $initialSnapshot['calendar']['gregorian_date'] }}
                            @if (! empty($initialSnapshot['calendar']['hijri_date']))
                                · {{ $initialSnapshot['calendar']['hijri_date'] }}
                            @endif
                        </p>
                    </div>
                </div>

                <div class="flex-1 min-h-0 flex flex-col gap-3">
                    <div class="flex-1 min-h-0 bg-[#171C24] border border-[#2B3444] rounded-[var(--radius-md)] p-5 flex flex-col justify-between">
                        @php $slides = $initialSnapshot['playlist'] ?? []; @endphp
                        @if (count($slides) > 0)
                            @foreach ($slides as $idx => $slide)
                                <div x-show="slideIndex === {{ $idx }}" class="space-y-2">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-[#202733] text-[#74A5F5] border border-[#2B3444]">{{ \Illuminate\Support\Facades\Lang::has('masjid.slide_types.'.$slide['type']) ? __('masjid.slide_types.'.$slide['type']) : $slide['type'] }}</span>
                                    <h3 class="text-xl sm:text-3xl font-bold text-[#F2F4F8]">{{ $slide['title'] }}</h3>
                                    @if (! empty($slide['data']['body']))
                                        <p class="text-sm sm:text-lg text-[#9BA6B8]">{{ \Illuminate\Support\Str::limit(strip_tags((string) $slide['data']['body']), 240) }}</p>
                                    @elseif (! empty($slide['data']['khutbah_theme']))
                                        <p class="text-base sm:text-xl font-bold text-[#F2F4F8]">Khatib: {{ $slide['data']['khatib_name'] }} — Imam: {{ $slide['data']['imam_name'] }}</p>
                                        <p class="text-sm sm:text-lg text-[#9BA6B8]">Tema: {{ $slide['data']['khutbah_theme'] }}</p>
                                    @elseif (! empty($slide['data']['closing_balance']))
                                        <p class="text-lg sm:text-2xl font-bold text-[#74A5F5]">Saldo Akhir: {{ $slide['data']['closing_balance'] }}</p>
                                        <p class="text-sm text-[#9BA6B8]">Periode: {{ $slide['data']['period_label'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                            <div class="flex items-center justify-between pt-3 border-t border-[#2B3444]">
                                <span class="text-xs sm:text-sm font-bold text-[#9BA6B8]">
                                    Slide <span x-text="slideIndex + 1"></span> / {{ count($slides) }}
                                </span>
                                <div class="flex gap-2">
                                    <button type="button" @click="slideIndex = (slideIndex - 1 + {{ count($slides) }}) % {{ count($slides) }}" class="px-3 py-1.5 text-xs font-bold rounded border border-[#435168] text-[#F2F4F8] bg-[#202733]">Sebelumnya</button>
                                    <button type="button" @click="slideIndex = (slideIndex + 1) % {{ count($slides) }}" class="px-3 py-1.5 text-xs font-bold rounded bg-[#74A5F5] text-[#0F1217]">Berikutnya</button>
                                </div>
                            </div>
                        @else
                            <div class="my-auto text-center space-y-2">
                                <p class="text-lg font-bold text-[#F2F4F8]">{{ $initialSnapshot['mosque']['name'] }}</p>
                                <p class="text-sm text-[#9BA6B8]">Belum ada slide konten aktif. Tambahkan kegiatan, pengumuman, atau jadwal Jumat lalu publikasikan.</p>
                            </div>
                        @endif
                    </div>

                    {{-- Option A Horizontal 5+3 Prayer Strip Preview --}}
                    <div class="bg-[#171C24] border border-[#2B3444] rounded-[var(--radius-md)] p-2.5 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                            <div class="flex flex-wrap items-center gap-2 text-[#9BA6B8]">
                                @foreach (['imsak', 'syuruq', 'dhuha'] as $sKey)
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#202733] border border-[#2B3444]">
                                        {{ __('masjid.prayers.'.$sKey) }}
                                        <strong class="text-[#F2F4F8] tabular-nums ml-1">{{ $initialSnapshot['prayer_schedule']['times'][$sKey] ?? '--:--' }}</strong>
                                    </span>
                                @endforeach
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full bg-[#202733] border border-[#74A5F5] text-[#74A5F5]">
                                Berikutnya: {{ $initialSnapshot['prayer_state']['next_prayer'] ? __('masjid.prayers.'.$initialSnapshot['prayer_state']['next_prayer']) : '-' }}
                            </span>
                        </div>
                        <div class="grid grid-cols-5 gap-2">
                            @foreach (['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $pKey)
                                @php
                                    $isNext = ($initialSnapshot['prayer_state']['next_prayer'] ?? null) === $pKey;
                                    $timeVal = $initialSnapshot['prayer_schedule']['times'][$pKey] ?? '--:--';
                                @endphp
                                <div @class([
                                    'flex flex-col items-center justify-center text-center py-2 px-1 rounded-lg border font-bold',
                                    'bg-[#74A5F5] border-[#74A5F5] text-[#0F1217]' => $isNext,
                                    'bg-[#202733] border-[#435168] text-[#F2F4F8]' => ! $isNext,
                                ])>
                                    <span class="text-[11px] uppercase tracking-wide">{{ __('masjid.prayers.'.$pKey) }}</span>
                                    <span class="text-base sm:text-xl tabular-nums leading-tight">{{ $timeVal ?? '--:--' }}</span>
                                    @if ($isNext)
                                        <span class="text-[10px] px-1.5 py-0.5 mt-0.5 rounded-full bg-[#0F1217] text-[#74A5F5]">BERIKUTNYA</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="bg-[#141A23] border border-[#2B3444] text-[#F2F4F8] rounded-[var(--radius-sm)] px-4 py-2 text-xs sm:text-sm font-bold truncate">
                    @if (! empty($initialSnapshot['running_text']))
                        {{ collect($initialSnapshot['running_text'])->pluck('text')->implode('   •   ') }}
                    @else
                        Teks berjalan dapat dikonfigurasi melalui Pengaturan Tampilan.
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

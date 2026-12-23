@extends('layouts.admin')

@section('title', __('masjid.nav.display_preview'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.display_preview')"
        description="Simulasikan tampilan 16:9 layar TV beserta seluruh 6 slide dan mode ibadah tanpa memengaruhi TV aktif di masjid."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.display.playlist.index')">Atur Slide</x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.display.index')">Status Layar</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    @php
        $slides = $initialSnapshot['playlist'] ?? [];
        $sep = $initialSnapshot['display_settings']['ticker_separator'] ?? '•';
    @endphp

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

        {{-- 16:9 Scaled Non-Live TV Preview Frame (Deep Mosque Emerald & Warm Matte Gold) --}}
        <div class="w-full max-w-6xl mx-auto rounded-[var(--radius-panel)] border-2 border-[#1F473A] bg-[#071612] p-3 shadow-sm">
            <div class="relative w-full aspect-video rounded-[var(--radius-lg)] overflow-hidden bg-[#071612] text-[#F5F7F2] flex flex-col justify-between p-3 gap-2.5">
                {{-- Simulated worship overlays --}}
                <div x-show="simMode === 'PRE_ADHAN'" x-cloak class="absolute inset-0 z-20 bg-[#0D251E] text-[#F5F7F2] flex flex-col items-center justify-center text-center p-8 gap-3">
                    <p class="text-xl sm:text-2xl font-bold text-[#E4BA5E]">Persiapan Sholat Berjamaah</p>
                    <p class="text-3xl sm:text-5xl font-bold">Waktu sholat Maghrib sebentar lagi</p>
                    <p class="text-4xl sm:text-6xl font-bold tabular-nums text-[#E4BA5E]">09:42</p>
                </div>

                <div x-show="simMode === 'ADHAN'" x-cloak class="absolute inset-0 z-20 bg-[#0D251E] text-[#F5F7F2] flex flex-col items-center justify-center text-center p-8 gap-4">
                    <p class="text-2xl font-bold text-[#E4BA5E]">Telah Masuk Waktu Sholat</p>
                    <p class="text-4xl sm:text-6xl font-bold">Waktu Adzan Maghrib</p>
                </div>

                <div x-show="simMode === 'IQAMAH'" x-cloak class="absolute inset-0 z-20 bg-[#0D251E] text-[#F5F7F2] flex flex-col items-center justify-center text-center p-8 gap-4">
                    <p class="text-2xl font-bold text-[#E4BA5E]">Menuju Iqamah — Maghrib</p>
                    <p class="text-6xl sm:text-8xl font-bold tabular-nums text-[#E4BA5E]">05:45</p>
                    <p class="text-xl sm:text-3xl font-bold max-w-2xl text-[#B8D0C6]">{{ __('masjid.prayers.iqamah_instruction') }}</p>
                </div>

                <div x-show="simMode === 'SALAH_DIM'" x-cloak class="absolute inset-0 z-20 bg-[#030907] text-[#203830] flex flex-col items-center justify-center text-center p-8">
                    <p class="text-lg font-bold">Mode Redup Sholat (#030907 — Layar Gelap &amp; Senyap)</p>
                </div>

                <div x-show="simMode === 'JUMUAH_KHUTBAH'" x-cloak class="absolute inset-0 z-20 bg-[#0D251E] text-[#F5F7F2] flex flex-col items-center justify-center text-center p-8 gap-4">
                    <p class="text-2xl font-bold text-[#E4BA5E]">Khutbah Jumat Sedang Berlangsung</p>
                    <p class="text-3xl sm:text-5xl font-bold max-w-3xl text-[#B8D0C6]">{{ __('masjid.prayers.khutbah_instruction') }}</p>
                </div>

                {{-- 1. Header Bar --}}
                <div class="grid grid-cols-12 items-center gap-3 bg-[#0D251E] border border-[#2F6654] rounded-[var(--radius-md)] px-4 py-2 shrink-0">
                    <div class="col-span-3 font-bold text-3xl sm:text-4xl tabular-nums text-[#F5F7F2]">
                        {{ now($mosque->timezone)->format('H:i') }}
                    </div>
                    <div class="col-span-6 text-center min-w-0">
                        <p class="font-bold text-base sm:text-xl text-[#F5F7F2] truncate">{{ $initialSnapshot['mosque']['name'] }}</p>
                        <p class="text-xs sm:text-sm text-[#B8D0C6] truncate">{{ $initialSnapshot['mosque']['short_address'] }}</p>
                    </div>
                    <div class="col-span-3 text-right min-w-0">
                        <p class="text-sm sm:text-base font-bold text-[#F5F7F2] truncate">{{ $initialSnapshot['calendar']['gregorian_date'] }}</p>
                        @if (! empty($initialSnapshot['calendar']['hijri_date']))
                            <p class="text-xs sm:text-sm font-bold text-[#E4BA5E] truncate">{{ $initialSnapshot['calendar']['hijri_date'] }}</p>
                        @endif
                    </div>
                </div>

                {{-- 2. Slide Stage --}}
                <div class="flex-1 min-h-0 bg-[#0D251E] border border-[#1F473A] rounded-[var(--radius-md)] p-4 flex flex-col justify-between overflow-hidden">
                    @if (count($slides) > 0)
                        <div class="flex-1 min-h-0 overflow-hidden">
                            @foreach ($slides as $idx => $slide)
                                @php $d = $slide['data'] ?? []; @endphp
                                <div x-show="slideIndex === {{ $idx }}" class="h-full flex flex-col justify-between gap-2 overflow-hidden">
                                    <div class="flex items-center justify-between gap-2 shrink-0">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-[#14352B] text-[#E4BA5E] border border-[#2F6654]">
                                            {{ \Illuminate\Support\Facades\Lang::has('masjid.slide_types.'.$slide['type']) ? __('masjid.slide_types.'.$slide['type']) : $slide['type'] }}
                                        </span>
                                        <span class="text-xs font-bold text-[#B8D0C6]">Durasi {{ $slide['duration_seconds'] ?? 25 }}d</span>
                                    </div>

                                    @if ($slide['type'] === 'friday_schedule')
                                        <div class="flex-1 min-h-0 flex flex-col justify-center gap-2">
                                            <h3 class="text-lg sm:text-2xl font-bold">{{ $slide['title'] }}</h3>
                                            <p class="text-sm font-bold text-[#E4BA5E]">{{ \Carbon\CarbonImmutable::parse($d['friday_date'])->translatedFormat('l, d F Y') }}</p>
                                            <div class="grid grid-cols-2 gap-3">
                                                <div class="p-3 rounded-lg bg-[#14352B] border border-[#E4BA5E]/60">
                                                    <p class="text-xs text-[#E4BA5E] font-bold">Imam &amp; Khatib</p>
                                                    <p class="text-sm sm:text-lg font-bold">{{ $d['khatib_name'] ?? '-' }}</p>
                                                </div>
                                                <div class="p-3 rounded-lg bg-[#14352B] border border-[#1F473A]">
                                                    <p class="text-xs text-[#B8D0C6] font-bold">Muadzin</p>
                                                    <p class="text-sm sm:text-lg font-bold">{{ $d['muadzin_name'] ?? '-' }}</p>
                                                </div>
                                            </div>
                                        </div>
                                    @elseif ($slide['type'] === 'finance_summary')
                                        <div class="flex-1 min-h-0 flex flex-col gap-2 overflow-hidden">
                                            <div class="flex items-center justify-between gap-2">
                                                <h3 class="text-base sm:text-xl font-bold">{{ $slide['title'] }} — {{ $d['period_label'] ?? '' }}</h3>
                                                <span class="text-xs sm:text-sm font-bold px-2.5 py-1 rounded bg-[#E4BA5E] text-[#071612] tabular-nums">Saldo: {{ $d['closing_balance'] ?? '-' }}</span>
                                            </div>
                                            <div class="grid grid-cols-2 gap-3 flex-1 min-h-0 overflow-hidden text-xs">
                                                <div class="rounded border border-[#1F473A] bg-[#14352B]/70 p-2 flex flex-col justify-between overflow-hidden">
                                                    <p class="font-bold text-[#5EE3A9] mb-1">Pemasukan (5 Terbaru)</p>
                                                    <div class="space-y-1 flex-1 overflow-hidden">
                                                        @foreach (array_slice($d['income_entries'] ?? [], 0, 5) as $row)
                                                            <div class="flex justify-between gap-2 border-b border-[#1F473A]/70 pb-0.5">
                                                                <span class="truncate text-[#B8D0C6]">{{ \Carbon\CarbonImmutable::parse($row['date'])->format('d/m') }} · {{ $row['description'] }}</span>
                                                                <span class="font-bold tabular-nums shrink-0 text-[#5EE3A9]">{{ $row['formatted_amount'] }}</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    <div class="flex justify-between font-bold pt-1 border-t border-[#2F6654] text-[#5EE3A9]">
                                                        <span>Total Pemasukan</span>
                                                        <span class="tabular-nums">{{ $d['total_income'] ?? 'Rp 0' }}</span>
                                                    </div>
                                                </div>
                                                <div class="rounded border border-[#1F473A] bg-[#14352B]/70 p-2 flex flex-col justify-between overflow-hidden">
                                                    <p class="font-bold text-[#F79088] mb-1">Pengeluaran (5 Terbaru)</p>
                                                    <div class="space-y-1 flex-1 overflow-hidden">
                                                        @foreach (array_slice($d['expense_entries'] ?? [], 0, 5) as $row)
                                                            <div class="flex justify-between gap-2 border-b border-[#1F473A]/70 pb-0.5">
                                                                <span class="truncate text-[#B8D0C6]">{{ \Carbon\CarbonImmutable::parse($row['date'])->format('d/m') }} · {{ $row['description'] }}</span>
                                                                <span class="font-bold tabular-nums shrink-0 text-[#F79088]">{{ $row['formatted_amount'] }}</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    <div class="flex justify-between font-bold pt-1 border-t border-[#2F6654] text-[#F79088]">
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
                                                    <div class="flex items-center justify-between gap-3 px-3 py-1.5 rounded bg-[#14352B] border border-[#1F473A]">
                                                        <span class="font-bold text-[#E4BA5E] whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($row['date'])->translatedFormat('d M Y') }}</span>
                                                        <span class="font-bold truncate">{{ $row['speaker_name'] }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @elseif ($slide['type'] === 'phbi_countdown')
                                        <div class="flex-1 min-h-0 flex flex-col items-center justify-center text-center gap-1">
                                            <p class="text-xs font-bold text-[#E4BA5E]">Peringatan Hari Besar Islam</p>
                                            <h3 class="text-xl sm:text-3xl font-bold">{{ $slide['title'] }}</h3>
                                            <p class="text-2xl sm:text-4xl font-bold text-[#E4BA5E] tabular-nums">
                                                {{ ! empty($d['is_today']) ? 'Hari Ini' : ($d['days_remaining'] ?? 0).' Hari Lagi' }}
                                            </p>
                                            <p class="text-xs sm:text-sm text-[#B8D0C6]">{{ \Carbon\CarbonImmutable::parse($d['event_date'])->translatedFormat('d F Y') }} {{ ! empty($d['hijri_reference']) ? '· '.$d['hijri_reference'] : '' }}</p>
                                        </div>
                                    @elseif ($slide['type'] === 'gallery' && ! empty($d['media_url']))
                                        <div class="flex-1 min-h-0 flex flex-col items-center justify-center gap-1 overflow-hidden">
                                            <div class="h-full max-w-full aspect-video rounded overflow-hidden bg-[#071612] border border-[#1F473A] flex items-center justify-center">
                                                <img src="{{ $d['media_url'] }}" alt="{{ $slide['title'] }}" class="h-full w-full {{ ($d['crop_mode'] ?? 'contain') === 'cover' ? 'object-cover' : 'object-contain' }}">
                                            </div>
                                        </div>
                                    @else
                                        <div class="flex-1 min-h-0 flex flex-col justify-center gap-2">
                                            <h3 class="text-xl sm:text-2xl font-bold text-[#F5F7F2]">{{ $slide['title'] }}</h3>
                                            @if (! empty($d['body']))
                                                <p class="text-sm sm:text-base text-[#B8D0C6]">{{ \Illuminate\Support\Str::limit(strip_tags((string) $d['body']), 200) }}</p>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-between pt-2 border-t border-[#1F473A] shrink-0">
                            <span class="text-xs sm:text-sm font-bold text-[#B8D0C6]">
                                Slide <span x-text="slideIndex + 1"></span> / {{ count($slides) }}
                            </span>
                            <div class="flex gap-2">
                                <button type="button" @click="slideIndex = (slideIndex - 1 + {{ count($slides) }}) % {{ count($slides) }}" class="px-3 py-1 text-xs font-bold rounded border border-[#2F6654] text-[#F5F7F2] bg-[#14352B]">Sebelumnya</button>
                                <button type="button" @click="slideIndex = (slideIndex + 1) % {{ count($slides) }}" class="px-3 py-1 text-xs font-bold rounded bg-[#E4BA5E] text-[#071612]">Berikutnya</button>
                            </div>
                        </div>
                    @else
                        <div class="my-auto text-center space-y-2">
                            <p class="text-lg font-bold text-[#F5F7F2]">{{ $initialSnapshot['mosque']['name'] }}</p>
                            <p class="text-sm text-[#B8D0C6]">Belum ada slide konten aktif.</p>
                        </div>
                    @endif
                </div>

                {{-- 3. Unified 7-Column Prayer Strip Preview --}}
                <div class="grid grid-cols-7 gap-1.5 shrink-0">
                    @foreach (['imsak', 'subuh', 'syuruq', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $pKey)
                        @php
                            $isNext = ($initialSnapshot['prayer_state']['next_prayer'] ?? null) === $pKey;
                            $timeVal = $initialSnapshot['prayer_schedule']['times'][$pKey] ?? '--:--';
                        @endphp
                        <div @class([
                            'flex flex-col items-center justify-center text-center py-1.5 px-1 rounded-lg border font-bold',
                            'bg-[#E4BA5E] border-[#E4BA5E] text-[#071612]' => $isNext,
                            'bg-[#0D251E] border-[#1F473A] text-[#F5F7F2]' => ! $isNext,
                        ])>
                            <span class="text-[10px] sm:text-xs uppercase">{{ __('masjid.prayers.'.$pKey) }}</span>
                            <span class="text-sm sm:text-lg tabular-nums leading-tight">{{ $timeVal ?? '--:--' }}</span>
                        </div>
                    @endforeach
                </div>

                {{-- 4. Running Text Preview --}}
                @if (($initialSnapshot['display_settings']['show_ticker'] ?? true) && ! empty($initialSnapshot['running_text']))
                    <div class="bg-[#0A1D17] border-t-2 border-[#E4BA5E] text-[#F5F7F2] rounded-[var(--radius-sm)] px-4 py-1.5 text-xs sm:text-sm font-bold truncate shrink-0">
                        {{ collect($initialSnapshot['running_text'])->pluck('text')->implode("   {$sep}   ") }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection

@extends('layouts.admin')

@section('title', __('masjid.nav.display_preview'))

@section('content')
    @php
        $slides = $initialSnapshot['playlist'] ?? [];
        $activeTheme = $initialSnapshot['display_settings']['theme'] ?? 'sky';
        $activeTimeMode = $initialSnapshot['display_settings']['time_mode'] ?? (($initialSnapshot['display_settings']['auto_night_mode'] ?? true) ? 'auto' : 'day');
        $canManageDisplay = auth()->user()->hasPermission('display.manage', $currentMosque->id);

        $slideOptions = collect($slides)->values()->map(static function (array $slide, int $idx): array {
            $typeKey = (string) ($slide['type'] ?? '');
            $typeLabel = \Illuminate\Support\Facades\Lang::has('masjid.slide_types.'.$typeKey)
                ? __('masjid.slide_types.'.$typeKey)
                : $typeKey;

            return [
                'index' => $idx,
                'title' => (string) ($slide['title'] ?? 'Slide '.($idx + 1)),
                'type_label' => $typeLabel,
                'duration' => (int) ($slide['duration_seconds'] ?? 25),
            ];
        })->all();
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.display_preview')"
        description="Simulasikan layar TV asli 16:9 secara langsung (seluruh slide, 5 tema soft-gradasi, mode siang/malam, dan mode ibadah/darurat) tanpa memengaruhi TV aktif di masjid."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="tv" :href="route('home')" target="_blank" rel="noopener noreferrer">
                Buka Layar Utama (/)
            </x-ui.button>
            @if ($canManageDisplay)
                <x-ui.button variant="secondary" icon="sliders" :href="route('admin.display.settings.edit')">
                    Tema &amp; Teks Berjalan
                </x-ui.button>
                <x-ui.button variant="secondary" icon="list" :href="route('admin.display.playlist.index')">
                    Atur Slide
                </x-ui.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <div
        x-data="displayPreviewController({
            initialTheme: '{{ $activeTheme }}',
            initialTimeMode: '{{ $activeTimeMode }}',
            totalSlides: {{ count($slideOptions) }}
        })"
        class="space-y-4"
    >
        {{-- Interactive Simulation Control Bar --}}
        <div class="admin-card space-y-4">
            {{-- Row 1: Worship & Emergency Mode Simulation --}}
            <div class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold text-sm text-[var(--color-ink-primary)]">Simulasi Mode Layar:</span>
                    <span class="text-xs font-bold text-[var(--color-ink-muted)]" x-text="frameReady ? 'Pratinjau terhubung ke mesin layar TV asli' : 'Memuat mesin layar TV...'"></span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ([
                        'LIVE' => 'Kondisi Aktual (Live)',
                        'NORMAL' => 'Normal',
                        'PRE_ADHAN' => 'Pra-Adzan',
                        'ADHAN' => 'Adzan',
                        'IQAMAH' => 'Iqamah',
                        'SALAH_DIM' => 'Mode Redup Sholat',
                        'JUMUAH_KHUTBAH' => 'Khutbah Jumat',
                        'EMERGENCY' => 'Darurat (Simulasi)',
                    ] as $modeKey => $modeLabel)
                        <button
                            type="button"
                            @click="setSimMode('{{ $modeKey }}')"
                            :class="simMode === '{{ $modeKey }}'
                                ? '{{ $modeKey === 'EMERGENCY' ? 'bg-[var(--color-danger-fg)] text-white border-[var(--color-danger-fg)]' : 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' }}'
                                : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)] hover:bg-[var(--color-surface-subtle)]'"
                            class="min-h-10 px-3.5 py-1.5 text-sm font-bold rounded-[var(--radius-md)] border transition cursor-pointer"
                        >
                            {{ $modeLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Row 2: Theme + Time Mode + Apply Directly to Live TV --}}
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-sm text-[var(--color-ink-primary)]">Pratinjau Tema:</span>
                    @foreach ([
                        'sky' => 'Biru Langit',
                        'navy' => 'Safir Lembut',
                        'paper' => 'Toska Mint',
                        'nusantara' => 'Giok Nusantara',
                        'walnut' => 'Pasir Hangat',
                    ] as $tKey => $tLabel)
                        <button
                            type="button"
                            @click="setTheme('{{ $tKey }}')"
                            :class="simTheme === '{{ $tKey }}' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)] hover:bg-[var(--color-surface-subtle)]'"
                            class="min-h-9 px-3 py-1 text-xs font-bold rounded-[var(--radius-md)] border transition cursor-pointer"
                        >
                            {{ $tLabel }}
                        </button>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-sm text-[var(--color-ink-primary)]">Waktu:</span>
                    @foreach ([
                        'auto' => 'Otomatis',
                        'day' => 'Siang (Terang)',
                        'night' => 'Malam (Cerah)',
                    ] as $tmKey => $tmLabel)
                        <button
                            type="button"
                            @click="setTimeMode('{{ $tmKey }}')"
                            :class="simTimeMode === '{{ $tmKey }}' ? 'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' : 'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)] hover:bg-[var(--color-surface-subtle)]'"
                            class="min-h-9 px-3 py-1 text-xs font-bold rounded-[var(--radius-md)] border transition cursor-pointer"
                        >
                            {{ $tmLabel }}
                        </button>
                    @endforeach

                    @if ($canManageDisplay)
                        <form
                            method="POST"
                            action="{{ route('admin.display.apply-theme') }}"
                            data-confirm-title="Terapkan Tema ke Layar TV?"
                            data-confirm-message="Terapkan tema dan mode siang/malam yang sedang dipratinjau ke layar TV utama (/) dan semua perangkat TV masjid?"
                            data-confirm-button="Ya, Terapkan"
                            data-confirm-tone="primary"
                            class="inline-flex"
                        >
                            @csrf
                            <input type="hidden" name="theme" :value="simTheme">
                            <input type="hidden" name="time_mode" :value="simTimeMode">
                            <x-ui.button type="submit" size="sm" icon="check">
                                Terapkan ke Layar TV
                            </x-ui.button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Real 16:9 Live TV Engine Viewport --}}
        <div
            x-ref="frameContainer"
            class="w-full max-w-6xl mx-auto rounded-[var(--radius-panel)] border-2 border-[var(--color-border-strong)] bg-[#0B1220] p-2 sm:p-3 shadow-md space-y-2.5"
        >
            <div class="relative w-full aspect-video rounded-[var(--radius-md)] overflow-hidden bg-black">
                <iframe
                    x-ref="frame"
                    @load="onFrameLoad()"
                    src="{{ route('admin.display.preview.frame', ['theme' => $activeTheme, 'time_mode' => $activeTimeMode]) }}"
                    title="Pratinjau Layar TV Masjid 16:9"
                    class="w-full h-full block border-0"
                    allow="fullscreen"
                ></iframe>
            </div>

            {{-- Synchronized Slide & Playback Controls --}}
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-2.5 px-1 text-white">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-white/15 tabular-nums" x-text="totalSlides > 0 ? ('Slide ' + (slideIndex + 1) + ' / ' + totalSlides) : 'Tanpa Slide'"></span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-white/10" x-text="'Mode: ' + simModeLabel"></span>
                    <span class="text-xs sm:text-sm font-medium text-white/85 truncate" x-text="slideTitle || 'Identitas Masjid'"></span>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if (count($slideOptions) > 0)
                        <label for="previewSlidePicker" class="sr-only">Pilih slide pratinjau</label>
                        <select
                            id="previewSlidePicker"
                            :value="slideIndex"
                            @change="goToSlide(Number($event.target.value))"
                            class="min-h-9 max-w-[16rem] px-2.5 py-1 text-xs font-bold rounded-[var(--radius-sm)] bg-white/10 text-white border border-white/25 focus:bg-[#132036]"
                        >
                            @foreach ($slideOptions as $opt)
                                <option value="{{ $opt['index'] }}" class="bg-[#132036] text-white">
                                    #{{ $opt['index'] + 1 }} · {{ $opt['type_label'] }} — {{ \Illuminate\Support\Str::limit($opt['title'], 32) }}
                                </option>
                            @endforeach
                        </select>

                        <button
                            type="button"
                            @click="prevSlide()"
                            class="min-h-9 px-3 text-xs font-bold rounded-[var(--radius-sm)] bg-white/15 hover:bg-white/25 border border-white/20 cursor-pointer"
                        >
                            &larr; Sebelumnya
                        </button>
                        <button
                            type="button"
                            @click="toggleAutoPlay()"
                            class="min-h-9 px-3 text-xs font-bold rounded-[var(--radius-sm)] bg-white/15 hover:bg-white/25 border border-white/20 cursor-pointer"
                            x-text="autoPlay ? 'Jeda Putar' : 'Lanjutkan Putar'"
                        >
                            Jeda Putar
                        </button>
                        <button
                            type="button"
                            @click="nextSlide()"
                            class="min-h-9 px-3 text-xs font-bold rounded-[var(--radius-sm)] bg-[var(--color-brand-primary)] hover:bg-[var(--color-brand-hover)] border border-white/20 cursor-pointer"
                        >
                            Berikutnya &rarr;
                        </button>
                    @endif

                    <button
                        type="button"
                        @click="toggleFullscreen()"
                        class="min-h-9 px-3 text-xs font-bold rounded-[var(--radius-sm)] bg-white/10 hover:bg-white/20 border border-white/25 cursor-pointer"
                    >
                        Layar Penuh
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

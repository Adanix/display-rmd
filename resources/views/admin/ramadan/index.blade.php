@extends('layouts.admin')

@section('title', __('masjid.nav.ramadan'))

@section('content')
    @php
        $canManageProgram = auth()->user()->hasPermission('program.manage', $currentMosque->id);
        $canManageDisplay = auth()->user()->hasPermission('display.manage', $currentMosque->id);
        $tarawihEnabled = (bool) ($enabledSlideTypes['ramadan_tarawih'] ?? true);
        $kuliahSubuhEnabled = (bool) ($enabledSlideTypes['ramadan_kuliah_subuh'] ?? true);
        $bukaBersamaEnabled = (bool) ($enabledSlideTypes['ramadan_buka_bersama'] ?? true);
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.ramadan')"
        description="Sinkronkan durasi Ramadhan (29/30 hari) dari API KHGT Muhammadiyah, lalu kelola jadwal Penceramah Tarawih, Kuliah Subuh + MC Subuh, dan Buka Bersama Jumat Sore + MC."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.ramadan.finance')">Lihat Keuangan Ramadhan</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Quick Show/Hide Controls for the 3 Ramadan Slides --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach ([
            ['type' => 'ramadan_tarawih', 'enabled' => $tarawihEnabled, 'title' => 'Slide Penceramah Tarawih', 'desc' => 'Highlight nama besar penceramah, ganti otomatis setelah Tarawih.'],
            ['type' => 'ramadan_kuliah_subuh', 'enabled' => $kuliahSubuhEnabled, 'title' => 'Slide Kuliah Subuh & MC', 'desc' => 'Highlight penceramah & petugas MC Subuh, ganti otomatis selesai Subuh.'],
            ['type' => 'ramadan_buka_bersama', 'enabled' => $bukaBersamaEnabled, 'title' => 'Slide Buka Bersama Jumat & MC', 'desc' => 'Jadwal buka bersama setiap Jumat sore selama Ramadhan + MC.'],
        ] as $card)
            <div class="admin-card flex flex-col justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold text-[15px]">{{ $card['title'] }}</p>
                        <x-ui.badge :status="$card['enabled'] ? 'visible' : 'hidden'" :label="$card['enabled'] ? 'Tampil' : 'Disembunyikan'" />
                    </div>
                    <p class="text-xs text-[var(--color-ink-muted)]">{{ $card['desc'] }}</p>
                </div>
                @if ($canManageDisplay)
                    <div class="flex justify-end pt-2 border-t border-[var(--color-border-subtle)]">
                        <form method="POST" action="{{ route('admin.display.playlist.types.update') }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="single_type" value="{{ $card['type'] }}">
                            <input type="hidden" name="enabled" value="{{ $card['enabled'] ? '0' : '1' }}">
                            <x-ui.button type="submit" size="sm" :variant="$card['enabled'] ? 'secondary' : 'primary'">
                                {{ $card['enabled'] ? 'Sembunyikan di TV' : 'Tampilkan di TV' }}
                            </x-ui.button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Sync or Create Ramadan Season via KHGT API (with collapsible Manual Fallback) --}}
    @if ($canManageProgram)
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4" x-data="{ showManualSeason: false }">
            <div class="lg:col-span-7 admin-card space-y-4">
                <div>
                    <h2 class="text-base font-bold">Sinkronkan Musim Ramadhan dari API KHGT Muhammadiyah</h2>
                    <p class="text-sm text-[var(--color-ink-muted)]">Otomatis mengambil tanggal 1 Ramadhan, akhir Ramadhan, 1 Syawal, jumlah hari (29 atau 30 hari), dan seluruh tanggal Jumat dari API KHGT resmi.</p>
                </div>
                <form method="POST" action="{{ route('admin.ramadan.seasons.sync-khgt') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                    @csrf
                    <div class="sm:col-span-4">
                        <x-ui.input name="hijri_year" label="Tahun Hijriah" type="number" min="1445" max="1500" :value="old('hijri_year', $activeSeason?->hijri_year ?? 1448)" required />
                    </div>
                    <div class="sm:col-span-4">
                        <x-ui.select name="status" label="Status Musim" :value="old('status', 'published')" :options="['published' => 'Dipublikasikan', 'draft' => 'Draf']" required />
                    </div>
                    <div class="sm:col-span-4">
                        <x-ui.button type="submit" icon="refresh" class="w-full">Ambil dari KHGT</x-ui.button>
                    </div>
                </form>
            </div>

            <div class="lg:col-span-5 admin-card flex flex-col justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold">Input Musim Manual (Cadangan)</h2>
                    <p class="text-sm text-[var(--color-ink-muted)]">Gunakan bila koneksi API KHGT sedang terkendala atau masjid ingin menetapkan tanggal khusus.</p>
                </div>
                <div>
                    <x-ui.button type="button" variant="secondary" size="sm" @click="showManualSeason = !showManualSeason">
                        <span x-text="showManualSeason ? 'Tutup Form Manual' : 'Buka Form Input Manual'">Buka Form Input Manual</span>
                    </x-ui.button>
                </div>
            </div>

            <div x-show="showManualSeason" x-cloak class="lg:col-span-12 admin-card space-y-4">
                <h3 class="font-bold text-base">Tambah Musim Ramadhan Secara Manual</h3>
                <form method="POST" action="{{ route('admin.ramadan.seasons.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-4 items-end">
                    @csrf
                    <x-ui.input name="hijri_year" label="Tahun Hijriah" type="number" min="1445" max="1500" value="1448" required />
                    <x-ui.input name="starts_on" label="1 Ramadhan (Masehi)" type="date" required />
                    <x-ui.input name="ends_on" label="Akhir Ramadhan" type="date" required />
                    <x-ui.input name="eid_fitri_date" label="1 Syawal (Opsional)" type="date" />
                    <x-ui.input name="pre_ramadan_display_days" label="Tampil Mulai H- (Hari)" type="number" min="0" max="60" value="7" />
                    <x-ui.select name="status" label="Status" :options="['published' => 'Dipublikasikan', 'draft' => 'Draf', 'archived' => 'Diarsipkan']" required />
                    <div class="md:col-span-2 lg:col-span-6 flex justify-end">
                        <x-ui.button type="submit" icon="plus">Simpan Musim Manual</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Season Selector Tabs --}}
    @if ($seasons->isNotEmpty() && $activeSeason !== null)
        @if ($seasons->count() > 1)
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-bold text-[var(--color-ink-muted)]">Pilih Musim:</span>
                @foreach ($seasons as $s)
                    <a
                        href="{{ route('admin.ramadan.index', ['season' => $s->id, 'tab' => $activeTab]) }}"
                        @class([
                            'min-h-10 px-4 inline-flex items-center gap-2 rounded-[var(--radius-md)] border font-bold text-sm',
                            'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' => $s->id === $activeSeason->id,
                            'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]' => $s->id !== $activeSeason->id,
                        ])
                    >
                        <span>Ramadhan {{ $s->hijri_year }} H ({{ $s->effectiveDurationDays() }} hari)</span>
                    </a>
                @endforeach
            </div>
        @endif

        <section class="admin-card space-y-5">
            {{-- Active Season Header --}}
            <div class="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-[var(--color-border-subtle)]">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2>Ramadhan {{ $activeSeason->hijri_year }} H</h2>
                        <x-ui.badge :status="$activeSeason->status" />
                        <x-ui.badge status="info" :label="$activeSeason->effectiveDurationDays().' Hari · '.($activeSeason->calendar_source === 'khgt' ? 'KHGT Muhammadiyah' : 'Manual')" />
                        @if ($activeSeason->force_show_now)
                            <x-ui.badge status="warning" label="Mode Uji Coba: Tampil Sekarang" />
                        @endif
                    </div>
                    <p class="text-sm text-[var(--color-ink-secondary)]">
                        1 Ramadhan: <strong>{{ $activeSeason->starts_on->translatedFormat('l, d M Y') }}</strong>
                        · Akhir Ramadhan: <strong>{{ $activeSeason->ends_on->translatedFormat('l, d M Y') }}</strong>
                        @if ($activeSeason->eid_fitri_date)
                            · 1 Syawal: <strong>{{ $activeSeason->eid_fitri_date->translatedFormat('d M Y') }}</strong>
                        @endif
                        · Mulai tayang otomatis: <strong>H-{{ $activeSeason->pre_ramadan_display_days ?? 7 }}</strong> ({{ $activeSeason->starts_on->copy()->subDays($activeSeason->pre_ramadan_display_days ?? 7)->translatedFormat('d M Y') }})
                    </p>
                </div>

                @if ($canManageProgram)
                    <form method="POST" action="{{ route('admin.ramadan.seasons.resync-khgt', $activeSeason) }}">
                        @csrf
                        <input type="hidden" name="tab" value="{{ $activeTab }}">
                        <x-ui.button type="submit" size="sm" variant="secondary" icon="refresh">Sinkronkan Ulang KHGT</x-ui.button>
                    </form>
                @endif
            </div>

            {{-- Sub-Tabs Navigation --}}
            <div class="flex flex-wrap gap-2 border-b border-[var(--color-border-subtle)] pb-3">
                @foreach ([
                    'tarawih' => 'Penceramah Tarawih ('.count($ramadanDays).' Malam)',
                    'kuliah_subuh' => 'Kuliah Subuh & MC ('.count($ramadanDays).' Hari)',
                    'buka_bersama' => 'Buka Bersama Jumat & MC ('.count($ramadanFridays).' Jumat)',
                    'lainnya' => 'Kegiatan Lainnya ('.$otherActivities->count().')',
                    'pengaturan' => 'Pengaturan Musim & Pergantian',
                ] as $tabKey => $tabLabel)
                    <a
                        href="{{ route('admin.ramadan.index', ['season' => $activeSeason->id, 'tab' => $tabKey]) }}"
                        @class([
                            'min-h-11 px-4 inline-flex items-center rounded-[var(--radius-md)] border font-bold text-sm transition-colors',
                            'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' => $activeTab === $tabKey,
                            'bg-[var(--color-canvas)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)] hover:bg-[var(--color-surface-subtle)]' => $activeTab !== $tabKey,
                        ])
                    >{{ $tabLabel }}</a>
                @endforeach
            </div>

            {{-- TAB 1: JADWAL PENCERAMAH TARAWIH (Exact KHGT Duration Rows) --}}
            @if ($activeTab === 'tarawih')
                <form method="POST" action="{{ route('admin.ramadan.tarawih.save', $activeSeason) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="font-bold text-sm">Aturan Pergantian Otomatis Penceramah Tarawih</p>
                                <p class="text-xs text-[var(--color-ink-muted)]">Malam ke-1 Tarawih mengikuti penanggalan Hijriah (mulai habis Maghrib/Isya sehari sebelum 1 Ramadhan Masehi). Highlight penceramah otomatis berpindah ke malam berikutnya setelah sholat Tarawih selesai.</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                            <label class="flex items-start gap-2.5 min-h-11 cursor-pointer">
                                <input type="hidden" name="tarawih_use_prayer_schedule" value="0">
                                <input type="checkbox" name="tarawih_use_prayer_schedule" value="1" @checked($activeSeason->tarawih_use_prayer_schedule) class="mt-1 w-5 h-5 accent-[var(--color-brand-primary)]">
                                <span class="text-sm font-bold">Gunakan otomatis waktu Isya + durasi Tarawih</span>
                            </label>
                            <x-ui.input name="tarawih_after_isya_minutes" label="Durasi Setelah Isya (Menit)" type="number" min="30" max="180" :value="$activeSeason->tarawih_after_isya_minutes ?? 90" />
                            <x-ui.input name="tarawih_switch_time" label="Jam Ganti Cadangan / Tetap (WIB)" type="time" :value="$activeSeason->tarawih_switch_time ?? '21:00'" />
                        </div>
                    </div>

                    <div class="overflow-x-auto border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-[var(--color-surface-subtle)] border-b border-[var(--color-border-subtle)] text-sm font-bold">
                                <tr>
                                    <th class="px-3 py-3 w-44">Malam Ramadhan</th>
                                    <th class="px-3 py-3 w-52">Tanggal Masehi</th>
                                    <th class="px-3 py-3">Nama Penceramah Tarawih</th>
                                    <th class="px-3 py-3">Tema / Catatan (Opsional)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--color-border-subtle)] text-sm">
                                @foreach ($ramadanDays as $day)
                                    @php
                                        $dNum = $day['ramadan_day'];
                                        $act = $tarawihByDay[$dNum] ?? null;
                                        $nightCarbon = \Carbon\CarbonImmutable::parse($day['tarawih_date']);
                                    @endphp
                                    <tr data-tarawih-row="{{ $dNum }}">
                                        <td class="px-3 py-2.5 font-bold whitespace-nowrap">
                                            Malam ke-{{ $dNum }}
                                            <span class="block text-xs font-normal text-[var(--color-ink-muted)]">{{ $dNum }} Ramadhan {{ $activeSeason->hijri_year }} H</span>
                                        </td>
                                        <td class="px-3 py-2.5 whitespace-nowrap text-[var(--color-ink-secondary)] font-semibold">
                                            {{ $nightCarbon->translatedFormat('l, d M Y') }}
                                            <span class="block text-xs font-normal text-[var(--color-ink-muted)]">Ba'da Isya</span>
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                type="text"
                                                name="rows[{{ $dNum }}][speaker_name]"
                                                value="{{ old("rows.{$dNum}.speaker_name", $act?->speaker_name ?? '') }}"
                                                placeholder="Contoh: Ust. Dr. H. Ahmad Fauzi, M.Ag."
                                                maxlength="160"
                                                @disabled(! $canManageProgram)
                                                class="w-full min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                            >
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                type="text"
                                                name="rows[{{ $dNum }}][topic]"
                                                value="{{ old("rows.{$dNum}.topic", $act?->topic ?? '') }}"
                                                placeholder="Tema ceramah / catatan singkat..."
                                                maxlength="200"
                                                @disabled(! $canManageProgram)
                                                class="w-full min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                            >
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($canManageProgram)
                        <div class="flex justify-end pt-2">
                            <x-ui.button type="submit" icon="check">Simpan Semua Jadwal Tarawih ({{ count($ramadanDays) }} Malam)</x-ui.button>
                        </div>
                    @endif
                </form>
            @endif

            {{-- TAB 2: JADWAL KULIAH SUBUH + PETUGAS MC SUBUH --}}
            @if ($activeTab === 'kuliah_subuh')
                <form method="POST" action="{{ route('admin.ramadan.kuliah-subuh.save', $activeSeason) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                        <div class="md:col-span-8">
                            <p class="font-bold text-sm">Jadwal Kuliah Subuh &amp; Petugas MC Subuh ({{ count($ramadanDays) }} Hari sesuai KHGT)</p>
                            <p class="text-xs text-[var(--color-ink-muted)]">Highlight nama besar penceramah &amp; petugas MC Subuh akan berganti otomatis ke hari berikutnya setelah jam pergantian selesai Kuliah Subuh.</p>
                        </div>
                        <div class="md:col-span-4">
                            <x-ui.input name="kuliah_subuh_switch_time" label="Jam Pergantian Setelah Kuliah Subuh" type="time" :value="$activeSeason->kuliah_subuh_switch_time ?? '06:15'" />
                        </div>
                    </div>

                    <div class="overflow-x-auto border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-[var(--color-surface-subtle)] border-b border-[var(--color-border-subtle)] text-sm font-bold">
                                <tr>
                                    <th class="px-3 py-3 w-40">Hari Ramadhan</th>
                                    <th class="px-3 py-3 w-48">Tanggal Masehi</th>
                                    <th class="px-3 py-3">Nama Penceramah Kuliah Subuh</th>
                                    <th class="px-3 py-3">Petugas MC Subuh</th>
                                    <th class="px-3 py-3">Tema (Opsional)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--color-border-subtle)] text-sm">
                                @foreach ($ramadanDays as $day)
                                    @php
                                        $dNum = $day['ramadan_day'];
                                        $act = $kuliahSubuhByDay[$dNum] ?? null;
                                        $dayCarbon = \Carbon\CarbonImmutable::parse($day['gregorian_date']);
                                    @endphp
                                    <tr data-subuh-row="{{ $dNum }}">
                                        <td class="px-3 py-2.5 font-bold whitespace-nowrap">
                                            {{ $dNum }} Ramadhan
                                            @if ($day['pasaran'])
                                                <span class="block text-xs font-normal text-[var(--color-ink-muted)]">{{ $day['pasaran'] }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 whitespace-nowrap text-[var(--color-ink-secondary)] font-semibold">
                                            {{ $dayCarbon->translatedFormat('l, d M Y') }}
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                type="text"
                                                name="rows[{{ $dNum }}][speaker_name]"
                                                value="{{ old("rows.{$dNum}.speaker_name", $act?->speaker_name ?? '') }}"
                                                placeholder="Nama penceramah Kuliah Subuh..."
                                                maxlength="160"
                                                @disabled(! $canManageProgram)
                                                class="w-full min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                            >
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                type="text"
                                                name="rows[{{ $dNum }}][mc_name]"
                                                value="{{ old("rows.{$dNum}.mc_name", $act?->mc_name ?? '') }}"
                                                placeholder="Nama petugas MC Subuh..."
                                                maxlength="160"
                                                @disabled(! $canManageProgram)
                                                class="w-full min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                            >
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                type="text"
                                                name="rows[{{ $dNum }}][topic]"
                                                value="{{ old("rows.{$dNum}.topic", $act?->topic ?? '') }}"
                                                placeholder="Tema (opsional)..."
                                                maxlength="200"
                                                @disabled(! $canManageProgram)
                                                class="w-full min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                            >
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($canManageProgram)
                        <div class="flex justify-end pt-2">
                            <x-ui.button type="submit" icon="check">Simpan Semua Jadwal Kuliah Subuh ({{ count($ramadanDays) }} Hari)</x-ui.button>
                        </div>
                    @endif
                </form>
            @endif

            {{-- TAB 3: JADWAL BUKA BERSAMA JUMAT SORE + PETUGAS MC --}}
            @if ($activeTab === 'buka_bersama')
                <form method="POST" action="{{ route('admin.ramadan.buka-bersama.save', $activeSeason) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                        <div class="md:col-span-8">
                            <p class="font-bold text-sm">Jadwal Buka Bersama Setiap Jumat Sore Ramadhan ({{ count($ramadanFridays) }} Jumat)</p>
                            <p class="text-xs text-[var(--color-ink-muted)]">Daftar tanggal Jumat di bawah otomatis dihitung dari rentang kalender Ramadhan KHGT {{ $activeSeason->hijri_year }} H.</p>
                        </div>
                        <div class="md:col-span-4">
                            <x-ui.input name="buka_bersama_switch_time" label="Jam Pergantian Setelah Buka Bersama" type="time" :value="$activeSeason->buka_bersama_switch_time ?? '18:30'" />
                        </div>
                    </div>

                    <div class="space-y-4">
                        @foreach ($ramadanFridays as $friday)
                            @php
                                $fDate = $friday['gregorian_date'];
                                $act = $bukaBersamaByDate[$fDate] ?? null;
                                $fCarbon = \Carbon\CarbonImmutable::parse($fDate);
                                $defaultStartTime = $act !== null ? $act->starts_at->setTimezone($currentMosque->timezone ?: 'Asia/Jakarta')->format('H:i') : '16:30';
                            @endphp
                            <div data-buka-row="{{ $fDate }}" class="p-4 rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-surface)] space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-[var(--color-border-subtle)]">
                                    <p class="font-bold text-[15px] text-[var(--color-brand-primary)]">
                                        Jumat ke-{{ $friday['friday_index'] }} Ramadhan — {{ $fCarbon->translatedFormat('l, d F Y') }}
                                    </p>
                                    <x-ui.badge status="info" :label="$friday['ramadan_day'].' Ramadhan '.$activeSeason->hijri_year.' H'" />
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                    <div class="flex flex-col gap-1">
                                        <label class="text-xs font-bold">Judul / Keterangan Acara</label>
                                        <input
                                            type="text"
                                            name="rows[{{ $fDate }}][title]"
                                            value="{{ old("rows.{$fDate}.title", $act?->title ?? '') }}"
                                            placeholder="Contoh: Buka Bersama & Kajian Menjelang Berbuka"
                                            maxlength="160"
                                            @disabled(! $canManageProgram)
                                            class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                        >
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="text-xs font-bold">Penceramah / Pengisi Acara</label>
                                        <input
                                            type="text"
                                            name="rows[{{ $fDate }}][speaker_name]"
                                            value="{{ old("rows.{$fDate}.speaker_name", $act?->speaker_name ?? '') }}"
                                            placeholder="Contoh: Ust. Dr. H. Salman Al-Farisi, M.Ag."
                                            maxlength="160"
                                            @disabled(! $canManageProgram)
                                            class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                        >
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="text-xs font-bold">Petugas MC Buka Bersama</label>
                                        <input
                                            type="text"
                                            name="rows[{{ $fDate }}][mc_name]"
                                            value="{{ old("rows.{$fDate}.mc_name", $act?->mc_name ?? '') }}"
                                            placeholder="Contoh: Sdr. Farhan Hakim"
                                            maxlength="160"
                                            @disabled(! $canManageProgram)
                                            class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                        >
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="text-xs font-bold">Jam Mulai</label>
                                        <input
                                            type="time"
                                            name="rows[{{ $fDate }}][start_time]"
                                            value="{{ old("rows.{$fDate}.start_time", $defaultStartTime) }}"
                                            @disabled(! $canManageProgram)
                                            class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                        >
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="text-xs font-bold">Lokasi / Area</label>
                                        <input
                                            type="text"
                                            name="rows[{{ $fDate }}][venue]"
                                            value="{{ old("rows.{$fDate}.venue", $act?->venue ?? 'Serambi Masjid') }}"
                                            maxlength="160"
                                            @disabled(! $canManageProgram)
                                            class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                        >
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="text-xs font-bold">Catatan Tambahan (Opsional)</label>
                                        <input
                                            type="text"
                                            name="rows[{{ $fDate }}][notes]"
                                            value="{{ old("rows.{$fDate}.notes", $act?->notes ?? '') }}"
                                            placeholder="Misal: Terbuka untuk seluruh jamaah & warga..."
                                            maxlength="500"
                                            @disabled(! $canManageProgram)
                                            class="min-h-10 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"
                                        >
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($canManageProgram)
                        <div class="flex justify-end pt-2">
                            <x-ui.button type="submit" icon="check">Simpan Semua Jadwal Buka Bersama Jumat</x-ui.button>
                        </div>
                    @endif
                </form>
            @endif

            {{-- TAB 4: KEGIATAN RAMADHAN LAINNYA --}}
            @if ($activeTab === 'lainnya')
                @if ($canManageProgram)
                    <form method="POST" action="{{ route('admin.ramadan.activities.store', $activeSeason) }}" class="grid grid-cols-1 md:grid-cols-3 gap-4 p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]">
                        @csrf
                        <x-ui.select name="activity_type" label="Jenis Kegiatan Ramadhan" :options="[
                            'kajian_ramadan' => 'Kajian Ramadhan',
                            'itikaf' => 'I\'tikaf',
                            'general_activity' => 'Kegiatan Ramadhan Lainnya',
                        ]" required />
                        <x-ui.input name="title" label="Judul Kegiatan" required />
                        <x-ui.input name="speaker_name" label="Ustadz / Penceramah" />
                        <x-ui.input name="date" label="Tanggal" type="date" required />
                        <x-ui.input name="start_time" label="Jam Mulai" type="time" value="16:00" required />
                        <x-ui.select name="status" label="Status" :options="['published' => 'Dipublikasikan', 'draft' => 'Draf']" required />
                        <div class="md:col-span-3 flex justify-end">
                            <x-ui.button type="submit" size="sm" icon="plus">Tambah Jadwal Kegiatan</x-ui.button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
                    @forelse ($otherActivities as $act)
                        <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <p class="font-bold">{{ $act->title }} <span class="text-sm font-normal text-[var(--color-ink-muted)]">({{ $act->activity_type->label() }})</span></p>
                                <p class="text-sm text-[var(--color-ink-secondary)]">
                                    {{ $act->date->translatedFormat('l, d M Y') }} · {{ $act->starts_at->setTimezone($currentMosque->timezone)->format('H:i') }}
                                    @if ($act->speaker_name) · Pemateri: {{ $act->speaker_name }} @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <x-ui.badge :status="$act->status" />
                                @if ($canManageProgram)
                                    <form
                                        method="POST"
                                        action="{{ route('admin.ramadan.activities.destroy', $act) }}"
                                        data-confirm-title="Hapus Kegiatan Ramadhan?"
                                        data-confirm-message="Hapus kegiatan {{ $act->title }}?"
                                        data-confirm-button="Ya, Hapus"
                                        data-confirm-tone="danger"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada kegiatan Ramadhan tambahan (I'tikaf / Kajian Khusus).</p>
                    @endforelse
                </div>
            @endif

            {{-- TAB 5: PENGATURAN MUSIM & WINDOW TAYANG H-7 --}}
            @if ($activeTab === 'pengaturan')
                <form method="POST" action="{{ route('admin.ramadan.seasons.update', $activeSeason) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="tab" value="pengaturan">

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <x-ui.input name="starts_on" label="Tanggal 1 Ramadhan" type="date" :value="$activeSeason->starts_on->format('Y-m-d')" required />
                        <x-ui.input name="ends_on" label="Tanggal Akhir Ramadhan" type="date" :value="$activeSeason->ends_on->format('Y-m-d')" required />
                        <x-ui.input name="eid_fitri_date" label="Tanggal Idul Fitri (1 Syawal)" type="date" :value="$activeSeason->eid_fitri_date?->format('Y-m-d')" />
                        <x-ui.select name="status" label="Status Musim" :value="$activeSeason->status" :options="['published' => 'Dipublikasikan', 'draft' => 'Draf (Tidak Tayang)', 'archived' => 'Diarsipkan']" required />
                        <x-ui.input name="pre_ramadan_display_days" label="Mulai Tampil di TV (H- Hari Sebelum Ramadhan)" type="number" min="0" max="60" :value="$activeSeason->pre_ramadan_display_days ?? 7" help="Default 7 hari sebelum 1 Ramadhan mulai tayang otomatis." />
                        <div class="flex items-center pt-5">
                            <input type="hidden" name="force_show_now" value="0">
                            <label class="flex items-start gap-2.5 cursor-pointer">
                                <input type="checkbox" name="force_show_now" value="1" @checked($activeSeason->force_show_now) class="mt-0.5 w-5 h-5 accent-[var(--color-brand-primary)]">
                                <span class="text-sm font-bold">
                                    Tampilkan sekarang di TV (lewati batas H-{{ $activeSeason->pre_ramadan_display_days ?? 7 }} untuk uji coba/pratinjau)
                                </span>
                            </label>
                        </div>
                    </div>

                    @if ($canManageProgram)
                        <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                            <x-ui.button type="submit">Simpan Pengaturan Musim</x-ui.button>
                        </div>
                    @endif
                </form>
            @endif
        </section>
    @else
        <x-ui.empty-state
            title="Belum ada musim Ramadhan dikonfigurasi"
            description="Klik 'Ambil dari KHGT' di atas untuk mengambil otomatis tanggal & durasi Ramadhan (29 atau 30 hari) dari API KHGT Muhammadiyah."
        />
    @endif
@endsection

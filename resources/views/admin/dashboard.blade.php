@extends('layouts.admin')

@section('title', __('masjid.nav.overview'))
@section('breadcrumb', __('masjid.nav.overview'))

@section('content')
    @php
        $user = auth()->user();
        $mosqueId = $currentMosque->id;
        $can = fn (string $perm): bool => $user !== null && $user->hasPermission($perm, $mosqueId);

        $prayerStateCode = $livePayload['prayer_state']['state'] ?? 'NORMAL';
        $prayerStateLabel = \Illuminate\Support\Facades\Lang::has('masjid.prayer_states.'.$prayerStateCode)
            ? __('masjid.prayer_states.'.$prayerStateCode)
            : 'Normal';

        $themeNames = [
            'navy' => 'Papan Stasiun',
            'paper' => 'Kertas Pengumuman',
            'nusantara' => 'Keramik Nusantara',
            'walnut' => 'Kayu & Lampu Hangat',
        ];
        $timeModeNames = [
            'auto' => 'Otomatis Siang/Malam',
            'day' => 'Selalu Siang',
            'night' => 'Selalu Malam (Cerah)',
        ];
        $activeThemeKey = $quickStats['active_theme'] ?? 'navy';
        $activeTimeModeKey = $quickStats['active_time_mode'] ?? 'auto';
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.overview')"
        description="Pusat kendali cepat untuk mengatur tampilan layar TV dan mengelola data harian masjid secara ringkas."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="tv" :href="route('home')" target="_blank" rel="noopener">
                Buka Layar Utama (/)
            </x-ui.button>
            @if ($can('display.view'))
                <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">
                    {{ __('masjid.actions.preview_tv') }}
                </x-ui.button>
            @endif
            @if ($can('display.manage'))
                <form method="POST" action="{{ route('admin.display.publish') }}">
                    @csrf
                    <x-ui.button type="submit" icon="refresh">{{ __('masjid.actions.publish') }}</x-ui.button>
                </form>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    @if ($health['issues'] !== [])
        <x-ui.alert tone="warning" title="Perhatian Operasional">
            <ul class="list-disc pl-5 space-y-1">
                @foreach ($health['issues'] as $issue)
                    <li>{{ $issue }}</li>
                @endforeach
            </ul>
            @if ($can('system.health'))
                <p class="pt-2"><a href="{{ route('admin.system.health') }}" class="underline font-bold">Lihat detail Kesehatan Sistem</a></p>
            @endif
        </x-ui.alert>
    @endif

    @if ($contentWarnings !== [])
        <x-ui.alert tone="info" title="Tindakan Konten Diperlukan">
            <ul class="list-disc pl-5 space-y-1">
                @foreach ($contentWarnings as $warn)
                    <li>
                        {{ $warn['message'] }}
                        <a href="{{ $warn['route'] }}" class="underline font-bold ml-1">Buka</a>
                    </li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    {{-- PILAR 1: Kendali Tampilan TV & Status Live --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <section class="lg:col-span-8 admin-card space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3 pb-3 border-b border-[var(--color-border-subtle)]">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-[var(--color-brand-primary)]">Pilar 1 · Atur Tampilan Layar TV</p>
                    <h2>Status &amp; Kendali Cepat Layar TV</h2>
                    <p class="text-sm text-[var(--color-ink-muted)]">
                        {{ $livePayload['calendar']['gregorian_date'] ?? '' }}
                        @if (! empty($livePayload['calendar']['hijri_date']))
                            — {{ $livePayload['calendar']['hijri_date'] }}
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.badge
                        :status="($livePayload['prayer_schedule']['verification_status'] ?? 'unavailable') === 'verified' ? 'verified' : 'warning'"
                        :label="($livePayload['prayer_schedule']['verification_status'] ?? 'unavailable') === 'verified' ? 'Jadwal Terverifikasi' : 'Jadwal Belum Tersedia'"
                    />
                    <x-ui.badge
                        :status="$quickStats['playlist_paused'] ? 'warning' : 'active'"
                        :label="$quickStats['playlist_paused'] ? 'Slide Dijeda' : 'Slide Berjalan'"
                    />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="p-3.5 rounded-[var(--radius-md)] bg-[var(--color-surface-subtle)]/70 border border-[var(--color-border-subtle)] space-y-1">
                    <p class="text-xs font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">Sholat Berikutnya</p>
                    @if (! empty($livePayload['prayer_state']['next_prayer']))
                        <p class="text-xl font-bold text-[var(--color-brand-primary)] capitalize">
                            {{ __('masjid.prayers.'.$livePayload['prayer_state']['next_prayer']) }}
                        </p>
                        <p class="text-sm font-bold text-[var(--color-ink-secondary)] tabular-nums">
                            {{ \Carbon\CarbonImmutable::parse($livePayload['prayer_state']['next_prayer_at'])->setTimezone($currentMosque->timezone)->format('H:i') }} WIB
                        </p>
                    @else
                        <p class="text-base font-bold text-[var(--color-ink-muted)]">{{ __('masjid.messages.not_available') }}</p>
                    @endif
                </div>

                <div class="p-3.5 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] space-y-1">
                    <p class="text-xs font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">Mode &amp; Slide Aktif</p>
                    <p class="text-xl font-bold text-[var(--color-ink-primary)]">{{ $prayerStateLabel }}</p>
                    <p class="text-sm text-[var(--color-ink-secondary)] tabular-nums">
                        <strong>{{ $quickStats['active_slides_count'] }}</strong> slide aktif · Versi <strong>{{ $latestSnapshot ? 'v'.$latestSnapshot->version : '-' }}</strong>
                    </p>
                </div>

                <div class="p-3.5 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] space-y-1">
                    <p class="text-xs font-bold uppercase tracking-wide text-[var(--color-ink-muted)]">Tema Layar Utama (/)</p>
                    <p class="text-lg font-bold text-[var(--color-ink-primary)] truncate">{{ $themeNames[$activeThemeKey] ?? $activeThemeKey }}</p>
                    <p class="text-xs font-medium text-[var(--color-ink-secondary)]">{{ $timeModeNames[$activeTimeModeKey] ?? $activeTimeModeKey }}</p>
                </div>
            </div>

            {{-- Quick Display Controls --}}
            <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                @if ($can('display.manage'))
                    <x-ui.button size="sm" variant="primary" icon="sliders" :href="route('admin.display.settings.edit')">
                        Ubah Tema &amp; Teks Berjalan
                    </x-ui.button>
                    <x-ui.button size="sm" variant="secondary" icon="list" :href="route('admin.display.playlist.index')">
                        Atur Slide ({{ $quickStats['active_slides_count'] }})
                    </x-ui.button>
                    <form method="POST" action="{{ route('admin.display.toggle-pause') }}">
                        @csrf
                        <x-ui.button type="submit" size="sm" variant="subtle">
                            {{ $quickStats['playlist_paused'] ? 'Lanjutkan Slide' : 'Jeda Slide' }}
                        </x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('admin.display.skip-slide') }}">
                        @csrf
                        <x-ui.button type="submit" size="sm" variant="subtle">
                            Lewati Slide
                        </x-ui.button>
                    </form>
                @endif
                @if ($can('display.view'))
                    <x-ui.button size="sm" variant="subtle" :href="route('admin.display.index')">
                        Status &amp; Darurat
                    </x-ui.button>
                @endif
            </div>
        </section>

        {{-- Right: TV Devices & Sync Health --}}
        <section class="lg:col-span-4 admin-card flex flex-col justify-between gap-4">
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-2 pb-3 border-b border-[var(--color-border-subtle)]">
                    <h2>Perangkat TV</h2>
                    @if ($can('device.view') || $can('device.manage'))
                        <a href="{{ route('admin.devices.index') }}" class="text-sm font-bold text-[var(--color-brand-primary)] underline">Kelola TV</a>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-2.5">
                    <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-success-bg)]/60 border border-[var(--color-border-subtle)]">
                        <dt class="text-xs font-bold text-[var(--color-success-fg)]">Terhubung</dt>
                        <dd class="kpi-number text-[var(--color-success-fg)]">{{ $health['devices']['online'] }}</dd>
                    </div>
                    <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-warning-bg)]/60 border border-[var(--color-border-subtle)]">
                        <dt class="text-xs font-bold text-[var(--color-warning-fg)]">Perlu Perhatian</dt>
                        <dd class="kpi-number text-[var(--color-warning-fg)]">{{ $health['devices']['degraded'] }}</dd>
                    </div>
                    <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-danger-bg)]/60 border border-[var(--color-border-subtle)]">
                        <dt class="text-xs font-bold text-[var(--color-danger-fg)]">Terputus</dt>
                        <dd class="kpi-number text-[var(--color-danger-fg)]">{{ $health['devices']['offline'] }}</dd>
                    </div>
                    <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-neutral-bg)] border border-[var(--color-border-subtle)]">
                        <dt class="text-xs font-bold text-[var(--color-neutral-fg)]">Dicabut</dt>
                        <dd class="kpi-number text-[var(--color-neutral-fg)]">{{ $health['devices']['revoked'] }}</dd>
                    </div>
                </dl>
            </div>

            <div class="pt-3 border-t border-[var(--color-border-subtle)] text-xs text-[var(--color-ink-secondary)] flex items-center justify-between gap-2">
                <span>
                    KHGT:
                    <strong>{{ $health['khgt']['last_success_at']?->setTimezone($currentMosque->timezone)->translatedFormat('d M H:i') ?? __('masjid.messages.not_available') }}</strong>
                </span>
                @if ($can('prayer.view'))
                    <a href="{{ route('admin.prayer.schedule.index') }}" class="font-bold text-[var(--color-brand-primary)] underline">Jadwal Sholat</a>
                @endif
            </div>
        </section>
    </div>

    {{-- PILAR 2: Pusat Manajemen Data Masjid --}}
    <section class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-[var(--color-brand-primary)]">Pilar 2 · Manajemen Data Masjid</p>
                <h2>Kelola Data &amp; Konten Layar TV</h2>
                <p class="text-sm text-[var(--color-ink-muted)]">Pilih modul di bawah untuk menambah atau memperbarui data yang tampil di layar TV masjid.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            {{-- 1. Jadwal Sholat Jumat --}}
            @if ($can('content.view') || $can('content.manage'))
                <article class="admin-card flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                    <x-ui.icon name="calendar" class="w-5 h-5" />
                                </span>
                                <div>
                                    <h3 class="text-base leading-tight">Jadwal Sholat Jumat</h3>
                                    <p class="text-xs text-[var(--color-ink-muted)]">{{ $thisFridayDate->translatedFormat('l, d F Y') }}</p>
                                </div>
                            </div>
                            @if ($fridaySchedule)
                                <x-ui.badge :status="$fridaySchedule->status" />
                            @else
                                <x-ui.badge status="warning" label="Belum diisi" />
                            @endif
                        </div>

                        @if ($fridaySchedule)
                            <div class="text-sm space-y-0.5 pt-1 text-[var(--color-ink-secondary)]">
                                <p><strong>Imam &amp; Khatib:</strong> {{ $fridaySchedule->khatib_name }}</p>
                                <p><strong>Muadzin:</strong> {{ $fridaySchedule->muadzin_name }}</p>
                            </div>
                        @else
                            <p class="text-sm text-[var(--color-ink-secondary)]">Lengkapi petugas Imam, Khatib &amp; Muadzin sebelum hari Jumat.</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.friday-schedules.index')">Kelola</x-ui.button>
                        @if ($can('content.manage'))
                            <x-ui.button size="sm" variant="subtle" icon="plus" :href="route('admin.friday-schedules.create')">Tambah</x-ui.button>
                        @endif
                    </div>
                </article>
            @endif

            {{-- 2. Jadwal Kultum --}}
            @if ($can('content.view') || $can('content.manage'))
                <article class="admin-card flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                    <x-ui.icon name="book" class="w-5 h-5" />
                                </span>
                                <div>
                                    <h3 class="text-base leading-tight">Jadwal Kultum</h3>
                                    <p class="text-xs text-[var(--color-ink-muted)]">Malam Ahad &amp; Jumat Pagi</p>
                                </div>
                            </div>
                            <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['upcoming_kultum_count'] }}</span>
                        </div>
                        <p class="text-sm text-[var(--color-ink-secondary)]">Jadwal penceramah kultum aktif yang akan datang di layar TV.</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.kultum-schedules.index')">Kelola</x-ui.button>
                        @if ($can('content.manage'))
                            <x-ui.button size="sm" variant="subtle" icon="plus" :href="route('admin.kultum-schedules.create')">Tambah</x-ui.button>
                        @endif
                    </div>
                </article>
            @endif

            {{-- 3. Kegiatan, Kajian & Pengumuman --}}
            @if ($can('content.view') || $can('content.draft') || $can('content.manage'))
                <article class="admin-card flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                    <x-ui.icon name="megaphone" class="w-5 h-5" />
                                </span>
                                <div>
                                    <h3 class="text-base leading-tight">Kegiatan &amp; Pengumuman</h3>
                                    <p class="text-xs text-[var(--color-ink-muted)]">Agenda 7 hari &amp; info jamaah</p>
                                </div>
                            </div>
                        </div>
                        <p class="text-sm text-[var(--color-ink-secondary)]">
                            <strong>{{ $upcomingEventsCount }}</strong> kegiatan pekan ini ·
                            <strong>{{ $quickStats['active_announcements_count'] }}</strong> pengumuman terpublikasi.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.events.index')">Kegiatan</x-ui.button>
                        <x-ui.button size="sm" variant="subtle" :href="route('admin.announcements.index')">Pengumuman</x-ui.button>
                    </div>
                </article>
            @endif

            {{-- 4. Poster 16:9 & Media --}}
            @if ($can('media.manage'))
                <article class="admin-card flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                    <x-ui.icon name="image" class="w-5 h-5" />
                                </span>
                                <div>
                                    <h3 class="text-base leading-tight">Poster 16:9 &amp; Media</h3>
                                    <p class="text-xs text-[var(--color-ink-muted)]">Galeri gambar &amp; logo masjid</p>
                                </div>
                            </div>
                            <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['active_posters_count'] }}</span>
                        </div>
                        <p class="text-sm text-[var(--color-ink-secondary)]">
                            Poster tampil di galeri TV.
                            @if ($quickStats['pending_media_count'] > 0)
                                <span class="font-bold text-[var(--color-warning-fg)]">{{ $quickStats['pending_media_count'] }} menunggu persetujuan.</span>
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.media.index')">Kelola Media</x-ui.button>
                    </div>
                </article>
            @endif

            {{-- 5. Booking Serambi Masjid --}}
            @if ($can('content.view') || $can('content.manage'))
                <article class="admin-card flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                    <x-ui.icon name="building" class="w-5 h-5" />
                                </span>
                                <div>
                                    <h3 class="text-base leading-tight">Booking Serambi Masjid</h3>
                                    <p class="text-xs text-[var(--color-ink-muted)]">Rapat, pertemuan &amp; pengajian</p>
                                </div>
                            </div>
                            <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['upcoming_serambi_count'] }}</span>
                        </div>
                        <p class="text-sm text-[var(--color-ink-secondary)]">
                            Jadwal penggunaan serambi mendatang.
                            @if ($quickStats['pending_serambi_count'] > 0)
                                <span class="font-bold text-[var(--color-warning-fg)]">{{ $quickStats['pending_serambi_count'] }} menunggu persetujuan.</span>
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.serambi-bookings.index')">Kelola Booking</x-ui.button>
                        <x-ui.button size="sm" variant="subtle" :href="route('serambi-booking.create')" target="_blank" rel="noopener">Form Publik</x-ui.button>
                    </div>
                </article>
            @endif

            {{-- 6. Keuangan & Donasi --}}
            @if ($canViewFinance || $can('finance.manage') || $can('donation.manage'))
                <article class="admin-card flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-success-bg)] text-[var(--color-success-fg)] inline-flex items-center justify-center shrink-0">
                                    <x-ui.icon name="wallet" class="w-5 h-5" />
                                </span>
                                <div>
                                    <h3 class="text-base leading-tight">Keuangan &amp; Donasi</h3>
                                    <p class="text-xs text-[var(--color-ink-muted)]">{{ $latestFinanceReport?->period_label ?? 'Laporan kas masjid' }}</p>
                                </div>
                            </div>
                            @if ($latestFinanceReport)
                                <x-ui.badge :status="$latestFinanceReport->status" />
                            @endif
                        </div>

                        @if ($latestFinanceReport)
                            <p class="text-xl font-bold text-[var(--color-brand-primary)] tabular-nums">
                                {{ \App\Support\IdrFormatter::format((string) $latestFinanceReport->closing_balance) }}
                            </p>
                        @else
                            <p class="text-sm text-[var(--color-ink-muted)]">{{ __('masjid.messages.not_available') }}</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                        @if ($can('finance.manage'))
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.finance.entries.index')">Buku Kas</x-ui.button>
                        @endif
                        @if ($canViewFinance)
                            <x-ui.button size="sm" variant="subtle" :href="route('admin.finance.reports.index')">Laporan</x-ui.button>
                        @endif
                        @if ($can('donation.manage') || $canViewFinance)
                            <x-ui.button size="sm" variant="subtle" :href="route('admin.finance.donation-instructions.index')">QRIS</x-ui.button>
                        @endif
                    </div>
                </article>
            @endif

            {{-- 7. Jadwal Sholat & Program Musiman / PHBI --}}
            @if ($can('prayer.view') || $can('program.view') || $can('program.manage'))
                <article class="admin-card flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                    <x-ui.icon name="moon" class="w-5 h-5" />
                                </span>
                                <div>
                                    <h3 class="text-base leading-tight">Ibadah, PHBI &amp; Musiman</h3>
                                    <p class="text-xs text-[var(--color-ink-muted)]">Sholat, Ramadhan, Qurban &amp; PHBI</p>
                                </div>
                            </div>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-[var(--color-surface-subtle)] text-[var(--color-ink-secondary)]">
                                {{ $quickStats['upcoming_phbi_count'] }} PHBI
                            </span>
                        </div>
                        <p class="text-sm text-[var(--color-ink-secondary)]">Sinkronisasi jadwal KHGT, hitung mundur hari besar Islam, serta jadwal Ramadhan &amp; Qurban.</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                        @if ($can('prayer.view'))
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.prayer.schedule.index')">Jadwal Sholat</x-ui.button>
                        @endif
                        @if ($can('content.view') || $can('content.manage'))
                            <x-ui.button size="sm" variant="subtle" :href="route('admin.phbi-events.index')">PHBI</x-ui.button>
                        @endif
                        @if ($can('program.view') || $can('program.manage'))
                            <x-ui.button size="sm" variant="subtle" :href="route('admin.ramadan.index')">Ramadhan</x-ui.button>
                            <x-ui.button size="sm" variant="subtle" :href="route('admin.qurban.index')">Qurban</x-ui.button>
                        @endif
                    </div>
                </article>
            @endif
        </div>
    </section>
@endsection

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
        $hasDataSections = $sections['worship'] || $sections['content'] || $sections['programs'] || $sections['finance'] || $sections['system'];
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.overview')"
        description="Menu dan ringkasan di bawah ditampilkan sesuai bagian/bidang dan peran akun Anda."
    >
        <x-slot:actions>
            @if ($roleLabels !== [])
                <div class="flex flex-wrap items-center gap-1.5 mr-1">
                    @foreach ($roleLabels as $roleLabel)
                        <x-ui.badge status="info" :label="$roleLabel" />
                    @endforeach
                </div>
            @endif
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
        <x-ui.alert tone="info" title="Tindakan Bidang Diperlukan">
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

    {{-- BIDANG 1: Layar TV & Perangkat --}}
    @if ($sections['tv'])
        <section class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-[var(--color-brand-primary)]">{{ __('masjid.nav.group_tv') }}</p>
                    <h2>Status &amp; Kendali Cepat Layar TV</h2>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                @if ($can('display.view') || $can('display.manage'))
                    <div class="{{ ($can('device.view') || $can('device.manage')) ? 'lg:col-span-8' : 'lg:col-span-12' }} admin-card space-y-5">
                        <div class="flex flex-wrap items-start justify-between gap-3 pb-3 border-b border-[var(--color-border-subtle)]">
                            <div>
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
                    </div>
                @endif

                @if ($can('device.view') || $can('device.manage'))
                    <div class="{{ ($can('display.view') || $can('display.manage')) ? 'lg:col-span-4' : 'lg:col-span-12' }} admin-card flex flex-col justify-between gap-4">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-[var(--color-border-subtle)]">
                                <h3>Perangkat TV</h3>
                                <a href="{{ route('admin.devices.index') }}" class="text-sm font-bold text-[var(--color-brand-primary)] underline">Kelola TV</a>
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
                    </div>
                @endif
            </div>
        </section>
    @endif

    @if ($hasDataSections)
        <section class="space-y-6">
            <div>
                <h2>Kelola Data &amp; Konten Layar TV</h2>
                <p class="text-sm text-[var(--color-ink-muted)]">Dikelompokkan berdasarkan bagian/bidang kerja yang dapat diakses akun Anda.</p>
            </div>

            {{-- BIDANG 2: Ibadah & Dakwah --}}
            @if ($sections['worship'])
                <div class="space-y-3 pt-2 border-t border-[var(--color-border-subtle)]">
                    <div class="flex items-center gap-2">
                        <x-ui.icon name="clock" class="w-5 h-5 text-[var(--color-brand-primary)]" />
                        <h3 class="text-base font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">{{ __('masjid.nav.group_worship') }}</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        @if ($can('content.manage'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="calendar" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Jadwal Sholat Jumat</h4>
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
                                            <p><strong>Muadzin:</strong> {{ $fridaySchedule->muadzin_name ?: 'Menyesuaikan jamaah' }}</p>
                                        </div>
                                    @else
                                        <p class="text-sm text-[var(--color-ink-secondary)]">Pilih tanggal Jumat dan isi petugas Imam &amp; Khatib (Muadzin opsional).</p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    <x-ui.button size="sm" variant="secondary" :href="route('admin.friday-schedules.index')">Kelola</x-ui.button>
                                    <x-ui.button size="sm" variant="subtle" icon="plus" :href="route('admin.friday-schedules.create')">Tambah</x-ui.button>
                                </div>
                            </article>

                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="book" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Jadwal Kultum</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Malam Ahad &amp; Jumat Pagi</p>
                                            </div>
                                        </div>
                                        <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['upcoming_kultum_count'] }}</span>
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Jadwal penceramah kultum aktif yang akan datang di layar TV.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    <x-ui.button size="sm" variant="secondary" :href="route('admin.kultum-schedules.index')">Kelola</x-ui.button>
                                    <x-ui.button size="sm" variant="subtle" icon="plus" :href="route('admin.kultum-schedules.create')">Tambah</x-ui.button>
                                </div>
                            </article>
                        @endif

                        @if ($can('prayer.view') || $can('prayer.manage') || $can('content.manage'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="moon" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Jadwal Sholat &amp; PHBI</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Sinkronisasi KHGT &amp; hitung mundur</p>
                                            </div>
                                        </div>
                                        @if ($can('content.manage'))
                                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-[var(--color-surface-subtle)] text-[var(--color-ink-secondary)]">
                                                {{ $quickStats['upcoming_phbi_count'] }} PHBI
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">
                                        @if ($todaySchedule)
                                            Jadwal sholat hari ini terverifikasi ({{ $todaySchedule->local_date->format('d/m/Y') }}).
                                        @else
                                            Kelola sinkronisasi waktu sholat harian, koreksi jam, dan hitung mundur PHBI.
                                        @endif
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    @if ($can('prayer.view'))
                                        <x-ui.button size="sm" variant="secondary" :href="route('admin.prayer.schedule.index')">Jadwal Sholat</x-ui.button>
                                    @endif
                                    @if ($can('prayer.manage'))
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.prayer.settings.edit')">Pengaturan</x-ui.button>
                                    @endif
                                    @if ($can('content.manage'))
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.phbi-events.index')">PHBI</x-ui.button>
                                    @endif
                                </div>
                            </article>
                        @endif
                    </div>
                </div>
            @endif

            {{-- BIDANG 3: Konten, Publikasi & Media --}}
            @if ($sections['content'])
                <div class="space-y-3 pt-2 border-t border-[var(--color-border-subtle)]">
                    <div class="flex items-center gap-2">
                        <x-ui.icon name="megaphone" class="w-5 h-5 text-[var(--color-brand-primary)]" />
                        <h3 class="text-base font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">{{ __('masjid.nav.group_content_media') }}</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <article class="admin-card flex flex-col justify-between gap-4">
                            <div class="space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                            <x-ui.icon name="megaphone" class="w-5 h-5" />
                                        </span>
                                        <div>
                                            <h4 class="text-base font-bold leading-tight">Kegiatan &amp; Pengumuman</h4>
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

                        @if ($can('education.manage') || $can('content.view'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="book" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Edukasi Islam</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Ayat, hadits &amp; adab masjid</p>
                                            </div>
                                        </div>
                                        <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['education_count'] }}</span>
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Siapkan kutipan edukasi Islami yang akan ditinjau sebelum tayang di TV.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    <x-ui.button size="sm" variant="secondary" :href="route('admin.education.index')">Kelola</x-ui.button>
                                    @if ($can('education.manage'))
                                        <x-ui.button size="sm" variant="subtle" icon="plus" :href="route('admin.education.create')">Tambah</x-ui.button>
                                    @endif
                                </div>
                            </article>
                        @endif

                        @if ($can('media.manage'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="image" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Poster 16:9 &amp; Media</h4>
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
                    </div>
                </div>
            @endif

            {{-- BIDANG 4: Layanan & Program Musiman --}}
            @if ($sections['programs'])
                <div class="space-y-3 pt-2 border-t border-[var(--color-border-subtle)]">
                    <div class="flex items-center gap-2">
                        <x-ui.icon name="building" class="w-5 h-5 text-[var(--color-brand-primary)]" />
                        <h3 class="text-base font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">{{ __('masjid.nav.group_programs') }}</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        @if ($can('content.manage'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="building" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Booking Serambi Masjid</h4>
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

                        @if ($can('program.view') || $can('program.manage'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="moon" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Program Ramadhan</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Tarawih, Kuliah Subuh &amp; Buka Bersama</p>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Atur musim Ramadhan, sinkronisasi tanggal KHGT, serta jadwal penceramah &amp; MC.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    <x-ui.button size="sm" variant="secondary" :href="route('admin.ramadan.index')">Kelola Ramadhan</x-ui.button>
                                </div>
                            </article>

                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="heart" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Program Qurban</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Hitung mundur &amp; data hewan</p>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Kelola jumlah sapi diterima, jadwal penyembelihan, dan distribusi daging qurban.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    <x-ui.button size="sm" variant="secondary" :href="route('admin.qurban.index')">Kelola Qurban</x-ui.button>
                                </div>
                            </article>
                        @endif
                    </div>
                </div>
            @endif

            {{-- BIDANG 5: Keuangan & Donasi --}}
            @if ($sections['finance'])
                <div class="space-y-3 pt-2 border-t border-[var(--color-border-subtle)]">
                    <div class="flex items-center gap-2">
                        <x-ui.icon name="wallet" class="w-5 h-5 text-[var(--color-brand-primary)]" />
                        <h3 class="text-base font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">{{ __('masjid.nav.group_finance_donation') }}</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        @if ($canViewFinance || $can('finance.manage'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-success-bg)] text-[var(--color-success-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="wallet" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Kas &amp; Laporan Keuangan</h4>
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
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.finance.accounts.index')">Rekening Dana</x-ui.button>
                                    @endif
                                    @if ($canViewFinance)
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.finance.reports.index')">Laporan</x-ui.button>
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.ramadan.finance')">Ramadhan</x-ui.button>
                                    @endif
                                </div>
                            </article>
                        @endif

                        @if ($canViewFinance || $can('donation.manage') || $can('donation.approve'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-success-bg)] text-[var(--color-success-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="qr" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">QRIS &amp; Rekening Donasi</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Verifikasi &amp; instruksi infak</p>
                                            </div>
                                        </div>
                                        <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['donation_count'] }}</span>
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Kelola instruksi rekening bank resmi dan gambar QRIS masjid untuk layar TV.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    <x-ui.button size="sm" variant="secondary" :href="route('admin.finance.donation-instructions.index')">Kelola Donasi</x-ui.button>
                                </div>
                            </article>
                        @endif

                        @if ($can('media.manage') && ! $canContentArea)
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="image" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">{{ __('masjid.nav.finance_media') }}</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Bukti transaksi &amp; gambar QRIS</p>
                                            </div>
                                        </div>
                                        <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['finance_media_count'] }}</span>
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Unggah lampiran kwitansi privat dan gambar QRIS untuk kebutuhan pembukuan serta donasi.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    <x-ui.button size="sm" variant="secondary" :href="route('admin.media.index')">Buka Media</x-ui.button>
                                </div>
                            </article>
                        @endif
                    </div>
                </div>
            @endif

            {{-- BIDANG 6: Administrasi & Sistem --}}
            @if ($sections['system'])
                <div class="space-y-3 pt-2 border-t border-[var(--color-border-subtle)]">
                    <div class="flex items-center gap-2">
                        <x-ui.icon name="settings" class="w-5 h-5 text-[var(--color-brand-primary)]" />
                        <h3 class="text-base font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">{{ __('masjid.nav.group_system') }}</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        @if ($can('mosque.view') || $can('mosque.manage') || $can('system.manage'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="building" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Profil Masjid &amp; Sistem</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)] truncate">{{ $currentMosque->name }}</p>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Perbarui nama, logo, alamat singkat, bahasa, serta pengaturan sistem masjid.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    @if ($can('mosque.view') || $can('mosque.manage'))
                                        <x-ui.button size="sm" variant="secondary" :href="route('admin.mosque-profile.edit')">Profil Masjid</x-ui.button>
                                    @endif
                                    @if ($can('system.manage'))
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.settings.edit')">Pengaturan Sistem</x-ui.button>
                                    @endif
                                </div>
                            </article>
                        @endif

                        @if ($can('user.manage') || $can('system.health') || $can('audit.view'))
                            <article class="admin-card flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-9 h-9 rounded-[var(--radius-md)] bg-[var(--color-info-bg)] text-[var(--color-info-fg)] inline-flex items-center justify-center shrink-0">
                                                <x-ui.icon name="shield" class="w-5 h-5" />
                                            </span>
                                            <div>
                                                <h4 class="text-base font-bold leading-tight">Pengguna, Kesehatan &amp; Audit</h4>
                                                <p class="text-xs text-[var(--color-ink-muted)]">Akses peran &amp; pemantauan sistem</p>
                                            </div>
                                        </div>
                                        @if ($can('user.manage'))
                                            <span class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ $quickStats['users_count'] }}</span>
                                        @endif
                                    </div>
                                    <p class="text-sm text-[var(--color-ink-secondary)]">Kelola akun pengurus sesuai bidang, pantau kesehatan layanan, dan tinjau log audit.</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-[var(--color-border-subtle)]">
                                    @if ($can('user.manage'))
                                        <x-ui.button size="sm" variant="secondary" :href="route('admin.users.index')">Pengguna</x-ui.button>
                                    @endif
                                    @if ($can('system.health'))
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.system.health')">Kesehatan</x-ui.button>
                                    @endif
                                    @if ($can('audit.view'))
                                        <x-ui.button size="sm" variant="subtle" :href="route('admin.audit-logs.index')">Log Audit</x-ui.button>
                                    @endif
                                </div>
                            </article>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    @endif
@endsection

@extends('layouts.admin')

@section('title', __('masjid.nav.overview'))
@section('breadcrumb', __('masjid.nav.overview'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.overview')"
        description="Ringkasan operasional layar TV, jadwal sholat, agenda masjid, dan status sistem secara langsung."
    >
        <x-slot:actions>
            @if (auth()->user()->hasPermission('display.view', $currentMosque->id))
                <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">
                    {{ __('masjid.actions.preview_tv') }}
                </x-ui.button>
            @endif
            @if (auth()->user()->hasPermission('display.manage', $currentMosque->id))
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
            @if (auth()->user()->hasPermission('system.health', $currentMosque->id))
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

    {{-- Editorial Operational Strip (varied asymmetric hierarchy, not 3 identical icon cards) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Left primary status panel --}}
        <section class="lg:col-span-7 admin-card space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-[var(--color-border-subtle)]">
                <div>
                    <h2>Status Layar & Waktu Sholat</h2>
                    <p class="text-sm text-[var(--color-ink-muted)]">
                        {{ $livePayload['calendar']['gregorian_date'] ?? '' }}
                        @if (! empty($livePayload['calendar']['hijri_date']))
                            — {{ $livePayload['calendar']['hijri_date'] }}
                        @endif
                    </p>
                </div>
                <x-ui.badge
                    :status="($livePayload['prayer_schedule']['verification_status'] ?? 'unavailable') === 'verified' ? 'verified' : 'warning'"
                    :label="($livePayload['prayer_schedule']['verification_status'] ?? 'unavailable') === 'verified' ? 'Jadwal Terverifikasi' : 'Jadwal Belum Tersedia'"
                />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="p-4 rounded-[var(--radius-md)] bg-[var(--color-surface-subtle)] border border-[var(--color-border-subtle)] space-y-1">
                    <p class="text-sm font-bold text-[var(--color-ink-secondary)]">Mode Tampilan Aktif</p>
                    <p class="text-2xl font-bold text-[var(--color-ink-primary)]">{{ \Illuminate\Support\Facades\Lang::has('masjid.prayer_states.'.($livePayload['prayer_state']['state'] ?? 'NORMAL')) ? __('masjid.prayer_states.'.($livePayload['prayer_state']['state'] ?? 'NORMAL')) : ($livePayload['prayer_state']['state'] ?? 'Normal') }}</p>
                    <p class="text-sm text-[var(--color-ink-muted)]">
                        Versi tampilan:
                        <strong>{{ $latestSnapshot ? 'v'.$latestSnapshot->version : __('masjid.messages.not_available') }}</strong>
                    </p>
                </div>

                <div class="p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] space-y-1">
                    <p class="text-sm font-bold text-[var(--color-ink-secondary)]">Sholat Wajib Berikutnya</p>
                    @if (! empty($livePayload['prayer_state']['next_prayer']))
                        <p class="text-2xl font-bold text-[var(--color-brand-primary)] capitalize">
                            {{ __('masjid.prayers.'.$livePayload['prayer_state']['next_prayer']) }}
                        </p>
                        <p class="text-sm text-[var(--color-ink-secondary)] tabular-nums">
                            {{ \Carbon\CarbonImmutable::parse($livePayload['prayer_state']['next_prayer_at'])->setTimezone($currentMosque->timezone)->format('H:i') }}
                            ({{ $currentMosque->timezone }})
                        </p>
                    @else
                        <p class="text-xl font-bold text-[var(--color-ink-muted)]">{{ __('masjid.messages.not_available') }}</p>
                        <a href="{{ route('admin.prayer.schedule.index') }}" class="text-sm font-bold text-[var(--color-brand-primary)] underline">Konfigurasi & sinkronkan jadwal</a>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-[var(--color-border-subtle)] text-sm">
                <span class="text-[var(--color-ink-secondary)]">
                    Sinkronisasi KHGT terakhir:
                    <strong>{{ $health['khgt']['last_success_at']?->setTimezone($currentMosque->timezone)->translatedFormat('d M Y H:i') ?? __('masjid.messages.not_available') }}</strong>
                </span>
                @if (auth()->user()->hasPermission('prayer.view', $currentMosque->id))
                    <a href="{{ route('admin.prayer.schedule.index') }}" class="font-bold text-[var(--color-brand-primary)] underline">Kelola Jadwal Sholat</a>
                @endif
            </div>
        </section>

        {{-- Right TV devices summary --}}
        <section class="lg:col-span-5 admin-card space-y-4">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-[var(--color-border-subtle)]">
                <h2>Perangkat TV Terhubung</h2>
                @if (auth()->user()->hasPermission('device.view', $currentMosque->id))
                    <a href="{{ route('admin.devices.index') }}" class="text-sm font-bold text-[var(--color-brand-primary)] underline">Kelola TV</a>
                @endif
            </div>

            <dl class="grid grid-cols-2 gap-3">
                <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-success-bg)]/60 border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-success-fg)]">Terhubung</dt>
                    <dd class="kpi-number text-[var(--color-success-fg)]">{{ $health['devices']['online'] }}</dd>
                </div>
                <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-warning-bg)]/60 border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-warning-fg)]">Perlu Perhatian</dt>
                    <dd class="kpi-number text-[var(--color-warning-fg)]">{{ $health['devices']['degraded'] }}</dd>
                </div>
                <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-danger-bg)]/60 border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-danger-fg)]">Terputus</dt>
                    <dd class="kpi-number text-[var(--color-danger-fg)]">{{ $health['devices']['offline'] }}</dd>
                </div>
                <div class="p-3 rounded-[var(--radius-md)] bg-[var(--color-neutral-bg)] border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-neutral-fg)]">Dicabut</dt>
                    <dd class="kpi-number text-[var(--color-neutral-fg)]">{{ $health['devices']['revoked'] }}</dd>
                </div>
            </dl>
        </section>
    </div>

    {{-- Secondary operational checklist row --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <section class="admin-card space-y-3">
            <h3>Jadwal Jumat Pekan Ini</h3>
            <p class="text-sm text-[var(--color-ink-muted)]">{{ $thisFridayDate->translatedFormat('l, d F Y') }}</p>
            @if ($fridaySchedule)
                <div class="space-y-1 text-[15px]">
                    <p><strong>Khatib:</strong> {{ $fridaySchedule->khatib_name }}</p>
                    <p><strong>Imam:</strong> {{ $fridaySchedule->imam_name }}</p>
                    <p><strong>Muadzin:</strong> {{ $fridaySchedule->muadzin_name }}</p>
                </div>
                <x-ui.badge :status="$fridaySchedule->status" />
            @else
                <x-ui.badge status="warning" label="Belum diisi" />
                <p class="text-sm text-[var(--color-ink-secondary)]">Lengkapi petugas dan jam khutbah sebelum hari Jumat.</p>
            @endif
            <div class="pt-2">
                <a href="{{ route('admin.friday-schedules.index') }}" class="text-sm font-bold text-[var(--color-brand-primary)] underline">Buka Jadwal Jumat</a>
            </div>
        </section>

        <section class="admin-card space-y-3">
            <h3>Kegiatan 7 Hari ke Depan</h3>
            <p class="kpi-number text-[var(--color-ink-primary)]">{{ $upcomingEventsCount }}</p>
            <p class="text-sm text-[var(--color-ink-secondary)]">Agenda dan kajian berstatus dipublikasikan yang segera berlangsung.</p>
            <div class="pt-2">
                <a href="{{ route('admin.events.index') }}" class="text-sm font-bold text-[var(--color-brand-primary)] underline">Lihat Daftar Kegiatan</a>
            </div>
        </section>

        @if ($canViewFinance)
            <section class="admin-card space-y-3">
                <h3>Laporan Keuangan Terakhir</h3>
                @if ($latestFinanceReport)
                    <p class="font-bold text-base">{{ $latestFinanceReport->period_label }}</p>
                    <p class="text-xl font-bold text-[var(--color-brand-primary)] tabular-nums">
                        {{ \App\Support\IdrFormatter::format((string) $latestFinanceReport->closing_balance) }}
                    </p>
                    <x-ui.badge :status="$latestFinanceReport->status" />
                @else
                    <p class="text-[15px] text-[var(--color-ink-muted)]">{{ __('masjid.messages.not_available') }}</p>
                @endif
                <div class="pt-2">
                    <a href="{{ route('admin.finance.reports.index') }}" class="text-sm font-bold text-[var(--color-brand-primary)] underline">Buka Laporan Keuangan</a>
                </div>
            </section>
        @endif
    </div>
@endsection

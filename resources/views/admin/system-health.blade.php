@extends('layouts.admin')

@section('title', __('masjid.nav.system_health'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.system_health')"
        description="Status infrastruktur basis data, cache, penyimpanan media, integrasi KHGT, dan perangkat TV."
    />

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <section class="admin-card space-y-3">
            <h3>Layanan Inti</h3>
            <ul class="space-y-2 text-[15px]">
                <li class="flex justify-between"><span>Basis Data</span><x-ui.badge :status="$health['services']['database'] ? 'healthy' : 'failed'" /></li>
                <li class="flex justify-between"><span>Tembolok (Cache)</span><x-ui.badge :status="$health['services']['cache'] ? 'healthy' : 'failed'" /></li>
                <li class="flex justify-between"><span>Penyimpanan Media</span><x-ui.badge :status="$health['services']['storage'] ? 'healthy' : 'failed'" /></li>
                <li class="flex justify-between"><span>Antrean Tertunda</span><strong class="tabular-nums">{{ $health['services']['pending_jobs'] }}</strong></li>
                <li class="flex justify-between"><span>Antrean Gagal</span><strong class="tabular-nums">{{ $health['services']['failed_jobs'] }}</strong></li>
            </ul>
        </section>

        <section class="admin-card space-y-3">
            <h3>Integrasi KHGT</h3>
            <ul class="space-y-2 text-[15px]">
                <li class="flex justify-between"><span>Jadwal Hari Ini</span><x-ui.badge :status="$health['khgt']['today_verified'] ? 'verified' : 'warning'" /></li>
                <li class="flex justify-between"><span>Cakupan Jadwal s.d.</span><strong class="tabular-nums">{{ $health['khgt']['coverage_until'] ?? '-' }}</strong></li>
                <li class="flex justify-between"><span>Kalender Hijriah</span><x-ui.badge :status="($health['khgt']['calendar_today_verified'] ?? false) ? 'verified' : 'warning'" :label="($health['khgt']['calendar_today_verified'] ?? false) ? 'KHGT Resmi' : 'Cadangan'" /></li>
                <li class="flex justify-between"><span>Cakupan Hijriah s.d.</span><strong class="tabular-nums">{{ $health['khgt']['calendar_coverage_until'] ?? '-' }}</strong></li>
                <li class="flex justify-between"><span>Koreksi Manual Aktif</span><strong class="tabular-nums">{{ $health['khgt']['active_overrides'] }}</strong></li>
                <li class="flex justify-between"><span>Sukses Terakhir</span><span class="text-sm">{{ $health['khgt']['last_success_at']?->setTimezone($currentMosque->timezone)->format('d M H:i') ?? '-' }}</span></li>
            </ul>
        </section>

        <section class="admin-card space-y-3">
            <h3>Versi & Perangkat</h3>
            <ul class="space-y-2 text-[15px]">
                <li class="flex justify-between"><span>Versi Aplikasi</span><strong class="font-mono">{{ $health['app_version'] }}</strong></li>
                <li class="flex justify-between"><span>PHP / Laravel</span><span class="font-mono text-sm">{{ $health['php_version'] }} / {{ $health['laravel_version'] }}</span></li>
                <li class="flex justify-between"><span>TV Terhubung</span><strong>{{ $health['devices']['online'] }} / {{ $health['devices']['total'] }}</strong></li>
                <li class="flex justify-between"><span>TV Terputus</span><strong>{{ $health['devices']['offline'] }}</strong></li>
            </ul>
        </section>
    </div>

    <x-ui.data-table caption="Riwayat sinkronisasi KHGT terakhir" :isEmpty="$recentSyncLogs->isEmpty()" emptyTitle="Belum ada riwayat sinkronisasi KHGT">
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Waktu</th>
                <th class="px-4 py-3">Operasi</th>
                <th class="px-4 py-3">HTTP / Durasi</th>
                <th class="px-4 py-3">Status</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($recentSyncLogs as $sync)
                <tr>
                    <td class="px-4 py-3 tabular-nums text-sm">{{ $sync->started_at->setTimezone($currentMosque->timezone)->format('d M Y H:i:s') }}</td>
                    <td class="px-4 py-3 font-mono text-sm">{{ $sync->operation }}</td>
                    <td class="px-4 py-3 tabular-nums text-sm">{{ $sync->http_status ?? '-' }} · {{ $sync->duration_ms ?? 0 }} ms</td>
                    <td class="px-4 py-3"><x-ui.badge :status="$sync->status === 'success' ? 'verified' : 'failed'" :label="$sync->status === 'success' ? 'Berhasil' : ($sync->error_code ?? 'Gagal')" /></td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($recentSyncLogs as $sync)
                <div class="admin-card space-y-1">
                    <div class="flex justify-between"><span class="font-mono text-sm font-bold">{{ $sync->operation }}</span><x-ui.badge :status="$sync->status === 'success' ? 'verified' : 'failed'" /></div>
                    <p class="text-xs text-[var(--color-ink-muted)]">{{ $sync->started_at->setTimezone($currentMosque->timezone)->format('d M Y H:i') }} · {{ $sync->duration_ms ?? 0 }} ms</p>
                </div>
            @endforeach
        </x-slot:mobile>
    </x-ui.data-table>
@endsection

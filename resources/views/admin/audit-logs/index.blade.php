@extends('layouts.admin')

@section('title', __('masjid.nav.audit_logs'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.audit_logs')"
        description="Catatan riwayat perubahan keamanan, publikasi TV, jadwal sholat, dan transaksi keuangan (hanya-tambah, tanpa rahasia)."
    />

    <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="admin-card flex flex-col sm:flex-row gap-3 items-end">
        <div class="flex-1 w-full">
            <x-ui.input name="action" label="Saring berdasarkan jenis aktivitas" :value="request('action')" help="Contoh: finance, auth, tv, prayer, event." />
        </div>
        <x-ui.button type="submit">{{ __('masjid.actions.filter') }}</x-ui.button>
    </form>

    <x-ui.data-table caption="Log audit sistem" :isEmpty="$logs->isEmpty()" emptyTitle="Belum ada catatan audit">
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Waktu</th>
                <th class="px-4 py-3">Aktor</th>
                <th class="px-4 py-3">Aktivitas</th>
                <th class="px-4 py-3">Detail Teredaksi</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($logs as $log)
                <tr>
                    <td class="px-4 py-3 tabular-nums whitespace-nowrap text-sm">{{ $log->created_at->setTimezone($currentMosque->timezone)->format('d M Y H:i:s') }}</td>
                    <td class="px-4 py-3 text-sm">
                        {{ $log->actorUser?->name ?? ($log->actorDevice ? 'TV: '.$log->actorDevice->name : 'Sistem') }}
                    </td>
                    <td class="px-4 py-3 font-mono text-sm font-bold">{{ $log->action }}</td>
                    <td class="px-4 py-3 text-xs font-mono text-[var(--color-ink-secondary)] max-w-md break-all">
                        {{ $log->after_json ? json_encode($log->after_json) : '-' }}
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($logs as $log)
                <div class="admin-card space-y-1">
                    <p class="font-mono text-sm font-bold">{{ $log->action }}</p>
                    <p class="text-xs text-[var(--color-ink-muted)]">{{ $log->created_at->setTimezone($currentMosque->timezone)->format('d M Y H:i') }} · {{ $log->actorUser?->name ?? 'Sistem' }}</p>
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $logs->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

@extends('layouts.admin')

@section('title', __('masjid.nav.devices'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.devices')"
        description="Pasangkan layar TV menggunakan kode 8 digit sekali pakai (berlaku 5 menit), pantau detak jantung perangkat, atau cabut akses TV."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('tv.pair')" target="_blank" rel="noopener noreferrer">Buka Halaman Pemasangan TV</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('generated_pairing_code'))
        <x-ui.alert tone="success" title="Kode Pemasangan TV 8 Digit (Sekali Pakai — Berlaku 5 Menit)">
            <p class="text-3xl font-mono font-bold tracking-[0.25em] py-2">{{ session('generated_pairing_code') }}</p>
            <p class="text-sm">Buka <strong>{{ route('tv.pair') }}</strong> pada browser kiosk TV lalu masukkan kode di atas. Kode tidak akan ditampilkan lagi setelah halaman ini ditutup.</p>
        </x-ui.alert>
    @endif

    @if (auth()->user()->hasPermission('device.manage', $currentMosque->id))
        <x-admin.form-section title="Tambah Perangkat TV Baru">
            <form method="POST" action="{{ route('admin.devices.pairing-codes.store') }}" class="flex flex-col sm:flex-row gap-4 items-end">
                @csrf
                <div class="flex-1 w-full">
                    <x-ui.input name="device_name" label="Nama Deskriptif TV (Contoh: TV Ruang Sholat Utama)" />
                </div>
                <x-ui.button type="submit" icon="plus">Buat Kode Pemasangan 8 Digit</x-ui.button>
            </form>
        </x-admin.form-section>
    @endif

    <x-ui.data-table
        caption="Daftar perangkat TV terpasang"
        :isEmpty="$devices->isEmpty()"
        emptyTitle="Belum ada perangkat TV terpasang"
        emptyDescription="Buat kode pemasangan 8 digit di atas lalu masukkan pada halaman pemasangan di layar TV."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Perangkat</th>
                <th class="px-4 py-3">Status & Terakhir Aktif</th>
                <th class="px-4 py-3">Versi Tampilan & Sinkronisasi Jam</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($devices as $device)
                @php $computed = $device->computedStatus(); @endphp
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $device->name }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">
                            ID ...{{ substr($device->id, -6) }} · v{{ $device->app_version ?? '-' }} · {{ $device->resolution ?? '-' }}
                        </p>
                    </td>
                    <td class="px-4 py-3 space-y-1">
                        <x-ui.badge :status="$computed->value" />
                        <p class="text-sm text-[var(--color-ink-muted)]">
                            {{ $device->last_seen_at ? $device->last_seen_at->setTimezone($currentMosque->timezone)->format('d M Y H:i:s') : 'Belum melapor' }}
                        </p>
                        @if ($computed === \App\Enums\DeviceStatus::Offline)
                            <p class="text-xs text-[var(--color-danger-fg)]">{{ __('masjid.messages.device_offline') }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <p>Versi Tampilan: <strong>{{ $device->last_snapshot_version ?? '-' }}</strong></p>
                        <p>Audio: <strong>{{ $device->audio_unlocked ? 'Siap' : 'Belum diuji' }}</strong> · Selisih waktu: {{ $device->clock_offset_ms !== null ? $device->clock_offset_ms.' ms' : '-' }}</p>
                        @if ($device->last_error_code)
                            <p class="text-xs text-[var(--color-warning-fg)]">Peringatan: {{ $device->last_error_code }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if (! $device->isRevoked() && auth()->user()->hasPermission('device.manage', $currentMosque->id))
                            <form
                                method="POST"
                                action="{{ route('admin.devices.revoke', $device) }}"
                                data-confirm-title="Cabut Akses Perangkat TV?"
                                data-confirm-message="Cabut akses perangkat TV {{ $device->name }}? TV harus dipasangkan ulang untuk kembali aktif."
                                data-confirm-button="Ya, Cabut Akses"
                                data-confirm-tone="danger"
                            >
                                @csrf
                                <x-ui.button type="submit" size="sm" variant="danger">{{ __('masjid.actions.revoke') }}</x-ui.button>
                            </form>
                        @elseif ($device->isRevoked())
                            <span class="text-xs text-[var(--color-ink-muted)]">Dicabut</span>
                        @else
                            <span class="text-xs text-[var(--color-ink-muted)]">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($devices as $device)
                <div class="admin-card space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-bold">{{ $device->name }}</p>
                        <x-ui.badge :status="$device->computedStatus()->value" />
                    </div>
                    <p class="text-sm text-[var(--color-ink-muted)]">Terakhir aktif: {{ $device->last_seen_at?->setTimezone($currentMosque->timezone)->format('d M Y H:i') ?? '-' }}</p>
                    @if (! $device->isRevoked() && auth()->user()->hasPermission('device.manage', $currentMosque->id))
                        <form
                            method="POST"
                            action="{{ route('admin.devices.revoke', $device) }}"
                            data-confirm-title="Cabut Akses Perangkat TV?"
                            data-confirm-message="Cabut akses perangkat TV {{ $device->name }}? TV harus dipasangkan ulang untuk kembali aktif."
                            data-confirm-button="Ya, Cabut Akses"
                            data-confirm-tone="danger"
                        >
                            @csrf
                            <x-ui.button type="submit" size="sm" variant="danger">{{ __('masjid.actions.revoke') }}</x-ui.button>
                        </form>
                    @endif
                </div>
            @endforeach
        </x-slot:mobile>
    </x-ui.data-table>
@endsection

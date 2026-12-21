@extends('layouts.admin')

@section('title', __('masjid.nav.friday_schedules'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.friday_schedules')"
        description="Kelola petugas Sholat Jumat (Imam, Khatib, Muadzin, Bilal) serta jam mulai khutbah dan sholat Jumat."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
            @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                <x-ui.button icon="plus" :href="route('admin.friday-schedules.create')">Tambah Jadwal Jumat</x-ui.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <x-ui.data-table
        caption="Daftar jadwal petugas Sholat Jumat"
        :isEmpty="$schedules->isEmpty()"
        emptyTitle="Belum ada jadwal Sholat Jumat"
        emptyDescription="Tambahkan jadwal Jumat pekan ini agar mode Khutbah Jumat dan informasi petugas tampil di layar TV."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Tanggal Jumat</th>
                <th class="px-4 py-3">Khatib & Imam</th>
                <th class="px-4 py-3">Muadzin / Bilal</th>
                <th class="px-4 py-3">Tema Khutbah</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($schedules as $item)
                <tr>
                    <td class="px-4 py-3 font-bold whitespace-nowrap">{{ $item->friday_date->translatedFormat('d M Y') }}</td>
                    <td class="px-4 py-3">
                        <p class="font-bold">Khatib: {{ $item->khatib_name }}</p>
                        <p class="text-sm text-[var(--color-ink-secondary)]">Imam: {{ $item->imam_name }}</p>
                    </td>
                    <td class="px-4 py-3">
                        <p>Muadzin: {{ $item->muadzin_name }}</p>
                        @if ($item->bilal_name)
                            <p class="text-sm text-[var(--color-ink-secondary)]">Bilal: {{ $item->bilal_name }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ $item->khutbah_theme }}</td>
                    <td class="px-4 py-3"><x-ui.badge :status="$item->status" /></td>
                    <td class="px-4 py-3">
                        @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.friday-schedules.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($schedules as $item)
                <div class="admin-card space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold">{{ $item->friday_date->translatedFormat('d M Y') }}</span>
                        <x-ui.badge :status="$item->status" />
                    </div>
                    <p class="text-[15px]"><strong>Khatib:</strong> {{ $item->khatib_name }}</p>
                    <p class="text-[15px]"><strong>Imam:</strong> {{ $item->imam_name }}</p>
                    <p class="text-[15px]"><strong>Muadzin:</strong> {{ $item->muadzin_name }}</p>
                    <p class="text-sm text-[var(--color-ink-secondary)]">{{ $item->khutbah_theme }}</p>
                    @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.friday-schedules.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                    @endif
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $schedules->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

@extends('layouts.admin')

@section('title', __('masjid.nav.friday_schedules'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.friday_schedules')"
        description="Slide #1 di Layar TV — kelola jadwal petugas Sholat Jumat (Tanggal, Imam & Khatib, dan Muadzin)."
    >
        <x-slot:actions>
            @if (auth()->user()->hasPermission('display.manage', $currentMosque->id))
                <form method="POST" action="{{ route('admin.display.playlist.types.update') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="single_type" value="friday_schedule">
                    <input type="hidden" name="enabled" value="{{ $fridaySlideEnabled ? '0' : '1' }}">
                    <x-ui.button type="submit" variant="secondary">
                        {{ $fridaySlideEnabled ? 'Sembunyikan Slide di TV' : 'Tampilkan Slide di TV' }}
                    </x-ui.button>
                </form>
            @endif
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
            @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                <x-ui.button icon="plus" :href="route('admin.friday-schedules.create')">Tambah Jadwal Jumat</x-ui.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <div class="admin-card flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-[var(--color-ink-secondary)]">
            Status Slide #1 (Jadwal Sholat Jumat) di Layar TV:
        </div>
        <x-ui.badge :status="$fridaySlideEnabled ? 'visible' : 'hidden'" :label="$fridaySlideEnabled ? 'Tampil di TV' : 'Disembunyikan dari TV'" />
    </div>

    <x-ui.data-table
        caption="Daftar jadwal petugas Sholat Jumat"
        :isEmpty="$schedules->isEmpty()"
        emptyTitle="Belum ada jadwal Sholat Jumat"
        emptyDescription="Tambahkan jadwal Jumat (Tanggal, Imam & Khatib, dan Muadzin) agar tampil pada Slide #1 layar TV."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Tanggal Jumat</th>
                <th class="px-4 py-3">Imam &amp; Khatib</th>
                <th class="px-4 py-3">Muadzin</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($schedules as $item)
                <tr>
                    <td class="px-4 py-3 font-bold whitespace-nowrap">{{ $item->friday_date->translatedFormat('l, d M Y') }}</td>
                    <td class="px-4 py-3 font-bold">{{ $item->khatib_name }}</td>
                    <td class="px-4 py-3">
                        @if (filled($item->muadzin_name))
                            {{ $item->muadzin_name }}
                        @else
                            <span class="text-sm italic text-[var(--color-ink-muted)]">Menyesuaikan jamaah</span>
                        @endif
                    </td>
                    <td class="px-4 py-3"><x-ui.badge :status="$item->status" /></td>
                    <td class="px-4 py-3">
                        @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button size="sm" variant="secondary" :href="route('admin.friday-schedules.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                                <form
                                    method="POST"
                                    action="{{ route('admin.friday-schedules.destroy', $item) }}"
                                    data-confirm-title="Hapus Jadwal Sholat Jumat?"
                                    data-confirm-message="Hapus jadwal Sholat Jumat tanggal {{ $item->friday_date->translatedFormat('d M Y') }}?"
                                    data-confirm-button="Ya, Hapus"
                                    data-confirm-tone="danger"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="danger">{{ __('masjid.actions.delete') }}</x-ui.button>
                                </form>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($schedules as $item)
                <div class="admin-card space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold">{{ $item->friday_date->translatedFormat('l, d M Y') }}</span>
                        <x-ui.badge :status="$item->status" />
                    </div>
                    <p class="text-[15px]"><strong>Imam &amp; Khatib:</strong> {{ $item->khatib_name }}</p>
                    <p class="text-[15px]">
                        <strong>Muadzin:</strong>
                        @if (filled($item->muadzin_name))
                            {{ $item->muadzin_name }}
                        @else
                            <span class="italic text-[var(--color-ink-muted)]">Menyesuaikan jamaah</span>
                        @endif
                    </p>
                    @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                        <div class="flex flex-wrap gap-2 pt-2">
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.friday-schedules.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                            <form
                                method="POST"
                                action="{{ route('admin.friday-schedules.destroy', $item) }}"
                                data-confirm-title="Hapus Jadwal Sholat Jumat?"
                                data-confirm-message="Hapus jadwal Sholat Jumat tanggal {{ $item->friday_date->translatedFormat('d M Y') }}?"
                                data-confirm-button="Ya, Hapus"
                                data-confirm-tone="danger"
                            >
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="sm" variant="danger">{{ __('masjid.actions.delete') }}</x-ui.button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $schedules->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

@extends('layouts.admin')

@section('title', __('masjid.nav.kultum_schedules'))

@section('content')
    @php
        $malamAhadEnabled = (bool) ($enabledSlideTypes['kultum_malam_ahad'] ?? true);
        $jumatPagiEnabled = (bool) ($enabledSlideTypes['kultum_jumat_pagi'] ?? true);
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.kultum_schedules')"
        description="Slide #3 (Kultum Malam Ahad ba'da Maghrib) dan Slide #4 (Kultum Jumat Pagi ba'da Subuh) — kelola penceramah dan tanggal."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
            @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                <x-ui.button icon="plus" :href="route('admin.kultum-schedules.create', $activeSlot ? ['slot' => $activeSlot] : [])">Tambah Jadwal Kultum</x-ui.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Slide Show/Hide Cards for Slide #3 and Slide #4 --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="admin-card flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="font-bold text-[15px]">Slide #3 — Kultum Malam Ahad (Ba'da Maghrib)</p>
                <p class="text-sm text-[var(--color-ink-muted)]">Tampil setelah Laporan Keuangan.</p>
            </div>
            <div class="flex items-center gap-2">
                <x-ui.badge :status="$malamAhadEnabled ? 'visible' : 'hidden'" :label="$malamAhadEnabled ? 'Tampil di TV' : 'Disembunyikan'" />
                @if (auth()->user()->hasPermission('display.manage', $currentMosque->id))
                    <form method="POST" action="{{ route('admin.display.playlist.types.update') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="single_type" value="kultum_malam_ahad">
                        <input type="hidden" name="enabled" value="{{ $malamAhadEnabled ? '0' : '1' }}">
                        <x-ui.button type="submit" size="sm" :variant="$malamAhadEnabled ? 'secondary' : 'primary'">
                            {{ $malamAhadEnabled ? 'Sembunyikan' : 'Tampilkan' }}
                        </x-ui.button>
                    </form>
                @endif
            </div>
        </div>

        <div class="admin-card flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="font-bold text-[15px]">Slide #4 — Kultum Jumat Pagi (Ba'da Subuh)</p>
                <p class="text-sm text-[var(--color-ink-muted)]">Tampil setelah Kultum Malam Ahad.</p>
            </div>
            <div class="flex items-center gap-2">
                <x-ui.badge :status="$jumatPagiEnabled ? 'visible' : 'hidden'" :label="$jumatPagiEnabled ? 'Tampil di TV' : 'Disembunyikan'" />
                @if (auth()->user()->hasPermission('display.manage', $currentMosque->id))
                    <form method="POST" action="{{ route('admin.display.playlist.types.update') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="single_type" value="kultum_jumat_pagi">
                        <input type="hidden" name="enabled" value="{{ $jumatPagiEnabled ? '0' : '1' }}">
                        <x-ui.button type="submit" size="sm" :variant="$jumatPagiEnabled ? 'secondary' : 'primary'">
                            {{ $jumatPagiEnabled ? 'Sembunyikan' : 'Tampilkan' }}
                        </x-ui.button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- Slot Filter Tabs --}}
    <div class="flex flex-wrap gap-2">
        <a
            href="{{ route('admin.kultum-schedules.index') }}"
            @class([
                'min-h-11 px-4 inline-flex items-center rounded-[var(--radius-md)] border font-bold text-sm',
                'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' => $activeSlot === '',
                'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]' => $activeSlot !== '',
            ])
        >Semua Sesi Kultum</a>
        @foreach ($slots as $slot)
            <a
                href="{{ route('admin.kultum-schedules.index', ['slot' => $slot->value]) }}"
                @class([
                    'min-h-11 px-4 inline-flex items-center rounded-[var(--radius-md)] border font-bold text-sm',
                    'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' => $activeSlot === $slot->value,
                    'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]' => $activeSlot !== $slot->value,
                ])
            >{{ $slot->label() }}</a>
        @endforeach
    </div>

    <x-ui.data-table
        caption="Daftar jadwal kultum rutin masjid"
        :isEmpty="$schedules->isEmpty()"
        emptyTitle="Belum ada jadwal kultum"
        emptyDescription="Tambahkan jadwal penceramah Kultum Malam Ahad (ba'da Maghrib) atau Kultum Jumat Pagi (ba'da Subuh)."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Tanggal</th>
                <th class="px-4 py-3">Sesi Kultum</th>
                <th class="px-4 py-3">Penceramah</th>
                <th class="px-4 py-3">Materi (Opsional)</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($schedules as $item)
                <tr>
                    <td class="px-4 py-3 font-bold whitespace-nowrap">{{ $item->schedule_date->translatedFormat('l, d M Y') }}</td>
                    <td class="px-4 py-3">
                        <x-ui.badge status="info" :label="$item->slot->label()" />
                    </td>
                    <td class="px-4 py-3 font-bold">{{ $item->speaker_name }}</td>
                    <td class="px-4 py-3 text-sm text-[var(--color-ink-secondary)]">{{ $item->topic ?: '-' }}</td>
                    <td class="px-4 py-3"><x-ui.badge :status="$item->status" /></td>
                    <td class="px-4 py-3">
                        @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button size="sm" variant="secondary" :href="route('admin.kultum-schedules.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                                <form
                                    method="POST"
                                    action="{{ route('admin.kultum-schedules.destroy', $item) }}"
                                    data-confirm-title="Hapus Jadwal Kultum?"
                                    data-confirm-message="Hapus jadwal kultum {{ $item->speaker_name }} tanggal {{ $item->schedule_date->translatedFormat('d M Y') }}?"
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
                        <span class="font-bold">{{ $item->schedule_date->translatedFormat('l, d M Y') }}</span>
                        <x-ui.badge :status="$item->status" />
                    </div>
                    <p class="text-sm font-bold text-[var(--color-brand-primary)]">{{ $item->slot->label() }}</p>
                    <p class="text-[15px]"><strong>Penceramah:</strong> {{ $item->speaker_name }}</p>
                    @if ($item->topic)
                        <p class="text-sm text-[var(--color-ink-secondary)]">{{ $item->topic }}</p>
                    @endif
                    @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                        <div class="flex flex-wrap gap-2 pt-2">
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.kultum-schedules.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                            <form
                                method="POST"
                                action="{{ route('admin.kultum-schedules.destroy', $item) }}"
                                data-confirm-title="Hapus Jadwal Kultum?"
                                data-confirm-message="Hapus jadwal kultum {{ $item->speaker_name }} tanggal {{ $item->schedule_date->translatedFormat('d M Y') }}?"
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

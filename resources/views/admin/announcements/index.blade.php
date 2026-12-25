@extends('layouts.admin')

@section('title', __('masjid.nav.announcements'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.announcements')"
        description="Kelola pengumuman umum, lelayu, barang hilang/ditemukan, parkir menghalangi, dan layanan masyarakat."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.display.index')">Pesan Darurat Kritis</x-ui.button>
            @if (auth()->user()->hasPermission('content.draft', $currentMosque->id))
                <x-ui.button icon="plus" :href="route('admin.announcements.create')">Buat Pengumuman</x-ui.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <x-ui.data-table
        caption="Daftar pengumuman dan layanan jamaah"
        :isEmpty="$announcements->isEmpty()"
        emptyTitle="Belum ada pengumuman"
        emptyDescription="Buat pengumuman umum, lelayu, atau informasi layanan jamaah dengan masa berlaku otomatis."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Judul & Kategori</th>
                <th class="px-4 py-3">Prioritas</th>
                <th class="px-4 py-3">Masa Tayang</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($announcements as $item)
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $item->contentItem->title }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $item->category->label() }}</p>
                    </td>
                    <td class="px-4 py-3"><x-ui.badge :status="$item->severity->value" /></td>
                    <td class="px-4 py-3 text-sm tabular-nums">
                        {{ $item->contentItem->starts_at?->setTimezone($currentMosque->timezone)->format('d M Y H:i') }} —
                        {{ $item->contentItem->ends_at?->setTimezone($currentMosque->timezone)->format('d M Y H:i') }}
                    </td>
                    <td class="px-4 py-3"><x-ui.badge :status="$item->contentItem->status->value" /></td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.announcements.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                            @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                                <form
                                    method="POST"
                                    action="{{ route('admin.announcements.destroy', $item) }}"
                                    data-confirm-title="Arsipkan Pengumuman?"
                                    data-confirm-message="Arsipkan pengumuman ini? Pengumuman yang diarsipkan tidak akan tampil di layar TV."
                                    data-confirm-button="Ya, Arsipkan"
                                    data-confirm-tone="danger"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="danger">Arsipkan</x-ui.button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($announcements as $item)
                <div class="admin-card space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold">{{ $item->contentItem->title }}</p>
                        <x-ui.badge :status="$item->contentItem->status->value" />
                    </div>
                    <p class="text-sm text-[var(--color-ink-secondary)]">Kategori: {{ $item->category->label() }} · Prioritas: {{ $item->severity->label() }}</p>
                    <x-ui.button size="sm" variant="secondary" :href="route('admin.announcements.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $announcements->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

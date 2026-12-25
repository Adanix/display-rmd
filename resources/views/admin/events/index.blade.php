@extends('layouts.admin')

@section('title', __('masjid.nav.events'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.events')"
        description="Kelola kajian, tabligh akbar, TPQ, tahsin, tahfidz, serta agenda masjid yang tampil di layar TV."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
            @if (auth()->user()->hasPermission('content.draft', $currentMosque->id))
                <x-ui.button icon="plus" :href="route('admin.events.create')">Tambah Kegiatan</x-ui.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.events.index') }}" class="admin-card grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <x-ui.input name="q" label="Cari judul / pemateri / lokasi" :value="request('q')" />
        <x-ui.select name="category" label="Kategori" placeholder="Semua kategori" :value="request('category')" :options="collect($categories)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" />
        <x-ui.select name="status" label="Status" placeholder="Semua status" :value="request('status')" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" />
        <x-ui.select name="per_page" label="Tampilkan" :value="request('per_page', 25)" :options="[15 => '15 baris', 25 => '25 baris', 50 => '50 baris', 100 => '100 baris']" />
        <div class="flex gap-2">
            <x-ui.button type="submit" class="flex-1">{{ __('masjid.actions.filter') }}</x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.events.index')">{{ __('masjid.actions.reset') }}</x-ui.button>
        </div>
    </form>

    <x-ui.data-table
        caption="Daftar kegiatan dan kajian masjid"
        :isEmpty="$events->isEmpty()"
        emptyTitle="Belum ada kegiatan atau kajian"
        emptyDescription="Tambahkan agenda kajian atau kegiatan jamaah untuk ditampilkan pada layar TV masjid."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Kegiatan</th>
                <th class="px-4 py-3">Pemateri & Lokasi</th>
                <th class="px-4 py-3">Jadwal</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($events as $event)
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $event->contentItem->title }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $event->category->label() }} · {{ $event->audience->label() }}</p>
                    </td>
                    <td class="px-4 py-3">
                        <p>{{ $event->speaker_name ?: '-' }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $event->venue ?: '-' }}</p>
                    </td>
                    <td class="px-4 py-3 tabular-nums whitespace-nowrap">
                        {{ $event->starts_at->setTimezone($currentMosque->timezone)->format('d M Y, H:i') }}
                    </td>
                    <td class="px-4 py-3"><x-ui.badge :status="$event->contentItem->status->value" /></td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-2">
                            @if (auth()->user()->hasPermission('content.draft', $currentMosque->id))
                                <x-ui.button size="sm" variant="secondary" :href="route('admin.events.edit', $event)">{{ __('masjid.actions.edit') }}</x-ui.button>
                                <form method="POST" action="{{ route('admin.events.duplicate', $event) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm" variant="subtle">{{ __('masjid.actions.duplicate') }}</x-ui.button>
                                </form>
                            @endif
                            @if (auth()->user()->hasPermission('content.manage', $currentMosque->id))
                                <form
                                    method="POST"
                                    action="{{ route('admin.events.destroy', $event) }}"
                                    data-confirm-title="Arsipkan Kegiatan?"
                                    data-confirm-message="Arsipkan kegiatan ini? Kegiatan tidak akan lagi ditampilkan di layar TV."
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
            @foreach ($events as $event)
                <div class="admin-card space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-base font-bold">{{ $event->contentItem->title }}</h3>
                        <x-ui.badge :status="$event->contentItem->status->value" />
                    </div>
                    <p class="text-sm text-[var(--color-ink-secondary)]">
                        {{ $event->starts_at->setTimezone($currentMosque->timezone)->format('d M Y, H:i') }} · {{ $event->venue ?: 'Masjid' }}
                    </p>
                    @if ($event->speaker_name)
                        <p class="text-sm"><strong>Pemateri:</strong> {{ $event->speaker_name }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2 pt-1">
                        @if (auth()->user()->hasPermission('content.draft', $currentMosque->id))
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.events.edit', $event)">{{ __('masjid.actions.edit') }}</x-ui.button>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $events->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

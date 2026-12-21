@extends('layouts.admin')

@section('title', __('masjid.nav.education'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.education')"
        description="Ayat Al-Qur'an, Hadits terverifikasi, dan adab masjid. Setiap kutipan agama wajib ditinjau dan disetujui sumbernya sebelum tampil di TV."
    >
        <x-slot:actions>
            @if (auth()->user()->hasPermission('education.manage', $currentMosque->id))
                <x-ui.button icon="plus" :href="route('admin.education.create')">Tambah Materi Edukasi</x-ui.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <x-ui.data-table
        caption="Daftar materi edukasi Islam"
        :isEmpty="$items->isEmpty()"
        emptyTitle="Belum ada materi edukasi Islam"
        emptyDescription="Tambahkan ayat Al-Qur'an, hadits shahih/hasan bersumber jelas, atau adab di dalam masjid."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Judul & Sumber</th>
                <th class="px-4 py-3">Teks Arab & Terjemahan</th>
                <th class="px-4 py-3">Peninjauan</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($items as $item)
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $item->contentItem->title }}</p>
                        <p class="text-sm text-[var(--color-ink-secondary)]">{{ $item->source_name }} — {{ $item->reference }} @if($item->grade) ({{ $item->grade }}) @endif</p>
                    </td>
                    <td class="px-4 py-3 max-w-md space-y-1">
                        @if ($item->arabic_text)
                            <p class="font-arabic text-xl text-right" dir="rtl" lang="ar">{{ \Illuminate\Support\Str::limit($item->arabic_text, 120) }}</p>
                        @endif
                        <p class="text-sm text-[var(--color-ink-secondary)]">{{ \Illuminate\Support\Str::limit($item->translation, 140) }}</p>
                    </td>
                    <td class="px-4 py-3 space-y-1">
                        <x-ui.badge :status="$item->isReviewed() ? 'verified' : 'pending_verification'" :label="$item->isReviewed() ? 'Ditinjau' : 'Belum Ditinjau'" />
                        <x-ui.badge :status="$item->contentItem->status->value" />
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button size="sm" variant="secondary" :href="route('admin.education.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                            @if (auth()->user()->hasPermission('education.review', $currentMosque->id) && (! $item->isReviewed() || $item->contentItem->status->value !== 'published'))
                                <form method="POST" action="{{ route('admin.education.review', $item) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm">Setujui & Publikasikan</x-ui.button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($items as $item)
                <div class="admin-card space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold">{{ $item->contentItem->title }}</p>
                        <x-ui.badge :status="$item->isReviewed() ? 'verified' : 'pending_verification'" />
                    </div>
                    @if ($item->arabic_text)
                        <p class="font-arabic text-2xl text-right" dir="rtl" lang="ar">{{ $item->arabic_text }}</p>
                    @endif
                    <p class="text-sm">{{ $item->translation }}</p>
                    <p class="text-xs text-[var(--color-ink-muted)]">{{ $item->source_name }} — {{ $item->reference }}</p>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.education.edit', $item)">{{ __('masjid.actions.edit') }}</x-ui.button>
                        @if (auth()->user()->hasPermission('education.review', $currentMosque->id) && ! $item->isReviewed())
                            <form method="POST" action="{{ route('admin.education.review', $item) }}">
                                @csrf
                                <x-ui.button type="submit" size="sm">Setujui & Publikasikan</x-ui.button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $items->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

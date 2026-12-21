@extends('layouts.admin')

@section('title', __('masjid.nav.ramadan'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.ramadan')"
        description="Kelola musim Ramadhan, jadwal imam/penceramah Tarawih, Kuliah Subuh, kajian Ramadhan, dan buka bersama Jumat sore."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.ramadan.finance')">Lihat Keuangan Ramadhan</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if (auth()->user()->hasPermission('program.manage', $currentMosque->id))
        <x-admin.form-section title="Buka Musim Ramadhan Baru">
            <form method="POST" action="{{ route('admin.ramadan.seasons.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                @csrf
                <x-ui.input name="hijri_year" label="Tahun Hijriah" type="number" min="1445" max="1500" value="1448" required />
                <x-ui.input name="starts_on" label="Mulai Ramadhan" type="date" required />
                <x-ui.input name="ends_on" label="Akhir Ramadhan" type="date" required />
                <x-ui.input name="eid_fitri_date" label="Tanggal Idul Fitri (Opsional)" type="date" />
                <x-ui.select name="status" label="Status" :options="['draft' => 'Draf', 'published' => 'Dipublikasikan', 'archived' => 'Diarsipkan']" required />
                <div class="md:col-span-2 lg:col-span-5 flex justify-end">
                    <x-ui.button type="submit" icon="plus">Simpan Musim Ramadhan</x-ui.button>
                </div>
            </form>
        </x-admin.form-section>
    @endif

    @forelse ($seasons as $season)
        <section class="admin-card space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-[var(--color-border-subtle)]">
                <div>
                    <h2>Ramadhan {{ $season->hijri_year }} H</h2>
                    <p class="text-sm text-[var(--color-ink-muted)]">{{ $season->starts_on->format('d M Y') }} – {{ $season->ends_on->format('d M Y') }}</p>
                </div>
                <x-ui.badge :status="$season->status" />
            </div>

            @if (auth()->user()->hasPermission('program.manage', $currentMosque->id))
                <form method="POST" action="{{ route('admin.ramadan.activities.store', $season) }}" class="grid grid-cols-1 md:grid-cols-3 gap-4 p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]">
                    @csrf
                    <x-ui.select name="activity_type" label="Jenis Kegiatan Ramadhan" :options="[
                        'tarawih' => 'Sholat Tarawih & Penceramah',
                        'kuliah_subuh' => 'Kuliah Subuh',
                        'friday_iftar_gathering' => 'Buka Bersama Jumat Sore & Ustadz',
                        'kajian_ramadan' => 'Kajian Ramadhan',
                        'itikaf' => 'I\'tikaf',
                        'general_activity' => 'Kegiatan Ramadhan Lainnya',
                    ]" required />
                    <x-ui.input name="title" label="Judul Kegiatan" required />
                    <x-ui.input name="speaker_name" label="Ustadz / Penceramah" />
                    <x-ui.input name="date" label="Tanggal" type="date" required />
                    <x-ui.input name="start_time" label="Jam Mulai" type="time" value="19:30" required />
                    <x-ui.select name="status" label="Status" :options="['published' => 'Dipublikasikan', 'draft' => 'Draf']" required />
                    <div class="md:col-span-3 flex justify-end">
                        <x-ui.button type="submit" size="sm" icon="plus">Tambah Jadwal Kegiatan</x-ui.button>
                    </div>
                </form>
            @endif

            <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
                @forelse ($season->activities as $act)
                    <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <p class="font-bold">{{ $act->title }} <span class="text-sm font-normal text-[var(--color-ink-muted)]">({{ $act->activity_type->label() }})</span></p>
                            <p class="text-sm text-[var(--color-ink-secondary)]">
                                {{ $act->date->format('d M Y') }} · {{ $act->starts_at->setTimezone($currentMosque->timezone)->format('H:i') }}
                                @if ($act->speaker_name) · Pemateri: {{ $act->speaker_name }} @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-ui.badge :status="$act->status" />
                            @if (auth()->user()->hasPermission('program.manage', $currentMosque->id))
                                <form method="POST" action="{{ route('admin.ramadan.activities.destroy', $act) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada jadwal kegiatan pada musim Ramadhan ini.</p>
                @endforelse
            </div>
        </section>
    @empty
        <x-ui.empty-state title="Belum ada musim Ramadhan dikonfigurasi" description="Musim Ramadhan tetap nonaktif hingga tanggal resminya ditetapkan oleh takmir." />
    @endforelse
@endsection

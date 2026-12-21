@extends('layouts.admin')

@section('title', __('masjid.nav.qurban'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.qurban')"
        description="Hitung mundur Idul Adha, pencatatan sapi qurban (pendaftar, terkonfirmasi, diterima), jadwal penyembelihan, dan distribusi daging."
    />

    @if (auth()->user()->hasPermission('program.manage', $currentMosque->id))
        <x-admin.form-section title="Buka Musim Qurban Baru">
            <form method="POST" action="{{ route('admin.qurban.seasons.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                @csrf
                <x-ui.input name="hijri_year" label="Tahun Hijriah" type="number" min="1445" max="1500" value="1448" required />
                <x-ui.input name="eid_adha_date" label="Tanggal Idul Adha" type="date" required />
                <x-ui.input name="target_cows" label="Target Jumlah Sapi (Opsional)" type="number" min="1" max="500" />
                <x-ui.select name="status" label="Status" :options="['draft' => 'Draf', 'published' => 'Dipublikasikan', 'archived' => 'Diarsipkan']" required />
                <x-ui.input name="slaughter_starts_at" label="Jadwal Penyembelihan" type="datetime-local" />
                <x-ui.input name="venue" label="Lokasi Penyembelihan" />
                <x-ui.input name="distribution_starts_at" label="Jadwal Pembagian Daging" type="datetime-local" />
                <x-ui.input name="distribution_venue" label="Lokasi Pembagian Daging" />
                <x-ui.textarea name="distribution_info" label="Petunjuk Pengambilan Daging" rows="2" class="md:col-span-2 lg:col-span-4" />

                <div class="md:col-span-2 lg:col-span-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-4">
                        <label class="inline-flex items-center gap-2 min-h-11"><input type="checkbox" name="countdown_enabled" value="1" checked class="w-5 h-5"> Tampilkan hitung mundur Idul Adha</label>
                        <label class="inline-flex items-center gap-2 min-h-11"><input type="checkbox" name="show_confirmed_count" value="1" class="w-5 h-5"> Tampilkan jumlah terkonfirmasi selain diterima</label>
                    </div>
                    <x-ui.button type="submit" icon="plus">Simpan Musim Qurban</x-ui.button>
                </div>
            </form>
        </x-admin.form-section>
    @endif

    @forelse ($seasons as $season)
        @php $counts = $season->cowCounts(); @endphp
        <section class="admin-card space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-[var(--color-border-subtle)]">
                <div>
                    <h2>Qurban {{ $season->hijri_year }} H — Idul Adha {{ $season->eid_adha_date->format('d M Y') }}</h2>
                    <p class="text-sm text-[var(--color-ink-secondary)]">
                        Diterima: <strong>{{ $counts['received'] }} sapi</strong> ·
                        Terkonfirmasi: <strong>{{ $counts['confirmed'] }}</strong> ·
                        Pendaftar: <strong>{{ $counts['pledged'] }}</strong>
                        @if ($season->target_cows) · Target: {{ $season->target_cows }} sapi @endif
                    </p>
                </div>
                <x-ui.badge :status="$season->status" />
            </div>

            @if (auth()->user()->hasPermission('program.manage', $currentMosque->id))
                <form method="POST" action="{{ route('admin.qurban.cows.store', $season) }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] items-end">
                    @csrf
                    <x-ui.input name="public_reference" label="Kode Sapi (Unik, misal SAPI-01)" required />
                    <x-ui.select name="status" label="Status Awal" :options="['pledged' => 'Pendaftar', 'confirmed' => 'Terkonfirmasi', 'received' => 'Diterima']" required />
                    <x-ui.input name="participant_private_label" label="Label Shohibul Qurban (Privat)" />
                    <x-ui.button type="submit" icon="plus">Catat Sapi</x-ui.button>
                </form>
            @endif

            <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
                @forelse ($season->cows as $cow)
                    <div class="p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div>
                            <p class="font-bold">{{ $cow->public_reference }} <x-ui.badge :status="$cow->status->value" class="ml-2" /></p>
                            <p class="text-sm text-[var(--color-ink-muted)]">
                                @if ($cow->participant_private_label) Peserta (privat admin): {{ $cow->participant_private_label }} · @endif
                                @if ($cow->received_at) Diterima: {{ $cow->received_at->setTimezone($currentMosque->timezone)->format('d M Y') }} @endif
                            </p>
                        </div>

                        @if ($cow->status !== \App\Enums\QurbanCowStatus::Received && $cow->status !== \App\Enums\QurbanCowStatus::Cancelled && auth()->user()->hasPermission('program.manage', $currentMosque->id))
                            <form method="POST" action="{{ route('admin.qurban.cows.status', $cow) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PUT')
                                <select name="status" aria-label="Status baru" class="min-h-11 px-3 border border-[var(--color-border-strong)] rounded bg-[var(--color-surface)] text-sm">
                                    <option value="confirmed" @selected($cow->status->value === 'confirmed')>Terkonfirmasi</option>
                                    <option value="received">Diterima</option>
                                    <option value="cancelled">Dibatalkan</option>
                                </select>
                                <input type="text" name="status_change_reason" placeholder="Alasan (wajib jika batal / lompat)" class="min-h-11 px-3 border border-[var(--color-border-strong)] rounded bg-[var(--color-surface)] text-sm">
                                <x-ui.button type="submit" size="sm" variant="secondary">Perbarui</x-ui.button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada catatan sapi qurban.</p>
                @endforelse
            </div>
        </section>
    @empty
        <x-ui.empty-state title="Belum ada musim Qurban aktif" description="Tambahkan musim Qurban saat persiapan Idul Adha dimulai." />
    @endforelse
@endsection

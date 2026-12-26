@extends('layouts.admin')

@section('title', $schedule->exists ? 'Ubah Jadwal Jumat' : 'Tambah Jadwal Jumat')

@section('content')
    @php
        $selectedDate = (string) old('friday_date', $defaultFridayDate ?? '');
        $dateError = $errors->first('friday_date');
    @endphp

    <x-admin.page-header
        :title="$schedule->exists ? 'Ubah Jadwal Sholat Jumat' : 'Tambah Jadwal Sholat Jumat'"
        description="Pilihan tanggal hanya menampilkan hari Jumat. Tanggal yang sudah terisi tidak dapat ditambahkan ulang dan harus diubah melalui jadwal yang sudah dibuat."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.friday-schedules.index')">{{ __('masjid.actions.back') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if (! $schedule->exists && ! empty($takenUpcomingSchedules))
        <x-ui.alert tone="info" title="Beberapa tanggal Jumat mendatang sudah terisi">
            <p class="text-sm mb-2">Untuk mengganti petugas pada tanggal yang sudah terisi, silakan pilih tombol <strong>Ubah</strong> di bawah ini:</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($takenUpcomingSchedules as $taken)
                    <a
                        href="{{ $taken['edit_url'] }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)] text-sm font-bold text-[var(--color-ink-primary)]"
                    >
                        <span>{{ $taken['label'] }}</span>
                        <span class="text-xs font-normal text-[var(--color-ink-muted)]">({{ $taken['existing_khatib'] }})</span>
                        <span class="text-[var(--color-brand-primary)] underline">Ubah</span>
                    </a>
                @endforeach
            </div>
        </x-ui.alert>
    @endif

    @if (! empty($allFridaysTaken))
        <x-ui.alert tone="warning" title="Seluruh tanggal Jumat 52 pekan ke depan sudah terisi">
            Tidak ada slot tanggal Jumat kosong yang tersedia untuk ditambahkan. Silakan ubah jadwal pada daftar Jadwal Sholat Jumat yang sudah ada.
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ $schedule->exists ? route('admin.friday-schedules.update', $schedule) : route('admin.friday-schedules.store') }}" class="space-y-6">
        @csrf
        @if ($schedule->exists)
            @method('PUT')
        @endif

        <x-admin.form-section title="Petugas Sholat Jumat">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1.5 min-w-0">
                    <label for="field_friday_date" class="text-[15px] font-bold text-[var(--color-ink-primary)]">
                        Tanggal Jumat
                        <span class="text-[var(--color-danger-fg)]" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="field_friday_date"
                        name="friday_date"
                        required
                        @disabled(! empty($allFridaysTaken))
                        @if ($dateError) aria-invalid="true" aria-describedby="field_friday_date_error" @else aria-describedby="field_friday_date_help" @endif
                        class="w-full min-h-12 px-3.5 py-2.5 text-base bg-[var(--color-surface)] text-[var(--color-ink-primary)] border rounded-[var(--radius-md)] disabled:bg-[var(--color-neutral-bg)] disabled:cursor-not-allowed {{ $dateError ? 'border-[var(--color-danger-fg)]' : 'border-[var(--color-border-strong)] focus:border-[var(--color-brand-primary)]' }}"
                    >
                        @foreach ($fridayOptions as $opt)
                            <option
                                value="{{ $opt['date'] }}"
                                @disabled($opt['is_taken'])
                                @selected($selectedDate === $opt['date'])
                            >
                                {{ $opt['label'] }}@if ($opt['is_taken']) — Sudah terisi ({{ $opt['existing_khatib'] }})@endif
                            </option>
                        @endforeach
                    </select>
                    @if ($dateError)
                        <p id="field_friday_date_error" role="alert" class="text-sm font-bold text-[var(--color-danger-fg)]">{{ $dateError }}</p>
                    @else
                        <p id="field_friday_date_help" class="text-sm text-[var(--color-ink-muted)]">Otomatis menampilkan hari Jumat kosong terdekat (52 pekan ke depan). Tanggal yang sudah terisi dinonaktifkan.</p>
                    @endif
                </div>

                <x-ui.select name="status" label="Status Publikasi" :value="$schedule->status ?? 'published'" :options="['published' => 'Dipublikasikan (Tampil di TV)', 'draft' => 'Draf (Belum Tampil)', 'cancelled' => 'Dibatalkan']" required />
                <x-ui.input name="khatib_name" label="Nama Imam & Khatib" :value="$schedule->khatib_name" required help="Petugas merangkap sebagai Imam sekaligus Khatib Jumat." />
                <x-ui.input name="muadzin_name" label="Nama Muadzin (Opsional)" :value="$schedule->muadzin_name" help="Opsional — kosongkan bila petugas adzan menyesuaikan jamaah yang hadir. Kolom Muadzin akan disembunyikan di Layar TV jika kosong." />
            </div>

            <x-ui.textarea name="notes" label="Catatan Singkat (Opsional)" rows="2" :value="$schedule->notes" />

            <div class="flex flex-wrap justify-end gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button variant="secondary" :href="route('admin.friday-schedules.index')">{{ __('masjid.actions.cancel') }}</x-ui.button>
                <x-ui.button type="submit" :disabled="! empty($allFridaysTaken)">Simpan Jadwal Jumat</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

@extends('layouts.admin')

@section('title', __('masjid.nav.serambi_bookings'))

@section('content')
    @php
        $canManage = auth()->user()->hasPermission('content.manage', $currentMosque->id);
        $canManageDisplay = auth()->user()->hasPermission('display.manage', $currentMosque->id);
        $tz = $currentMosque->prayerRule?->timezone ?: ($currentMosque->timezone ?: 'Asia/Jakarta');
        $tzAbbr = \App\Support\MosqueTimezone::abbreviation($tz);
    @endphp

    <x-admin.page-header
        :title="__('masjid.nav.serambi_bookings')"
        description="Kelola jadwal pemakaian/booking Serambi Masjid (rapat, pertemuan, pengajian, dsb.) serta tautan formulir booking publik tanpa login."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
            <x-ui.button variant="secondary" :href="$publicBookingUrl" target="_blank" rel="noopener noreferrer">Buka Form Publik</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Top Control Strip: Slide Visibility + Public No-Login Form Link --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-5 admin-card flex flex-col justify-between gap-3">
            <div class="space-y-1">
                <div class="flex items-start justify-between gap-2">
                    <p class="font-bold text-[15px]">Slide Informasi Serambi Masjid di TV</p>
                    <x-ui.badge :status="$serambiSlideEnabled ? 'visible' : 'hidden'" :label="$serambiSlideEnabled ? 'Tampil di TV' : 'Disembunyikan'" />
                </div>
                <p class="text-xs text-[var(--color-ink-muted)]">
                    Slide hanya otomatis tampil saat ada jadwal booking yang sudah memasuki <strong>Tanggal Mulai Tampil TV</strong> dan belum berakhir. Nomor HP/WA pemohon ikut ditampilkan di TV untuk memudahkan koordinasi.
                </p>
            </div>
            @if ($canManageDisplay)
                <div class="flex justify-end pt-2 border-t border-[var(--color-border-subtle)]">
                    <form method="POST" action="{{ route('admin.display.playlist.types.update') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="single_type" value="serambi_booking">
                        <input type="hidden" name="enabled" value="{{ $serambiSlideEnabled ? '0' : '1' }}">
                        <x-ui.button type="submit" size="sm" :variant="$serambiSlideEnabled ? 'secondary' : 'primary'">
                            {{ $serambiSlideEnabled ? 'Sembunyikan Slide di TV' : 'Tampilkan Slide di TV' }}
                        </x-ui.button>
                    </form>
                </div>
            @endif
        </div>

        <div class="lg:col-span-7 admin-card space-y-3" x-data='@json(["copied" => false, "bookingUrl" => $publicBookingUrl])'>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="font-bold text-[15px]">Link Form Booking Serambi Tanpa Login</p>
                    <p class="text-xs text-[var(--color-ink-muted)]">Bagikan tautan ini via WhatsApp grup warga/takmir agar pemohon cukup mengisi formulir tanpa akun.</p>
                </div>
                <x-ui.badge :status="$publicBookingEnabled ? 'active' : 'inactive'" :label="$publicBookingEnabled ? 'Form Dibuka' : 'Form Ditutup'" />
            </div>

            <div class="flex flex-col sm:flex-row gap-2">
                <input
                    type="text"
                    readonly
                    value="{{ $publicBookingUrl }}"
                    aria-label="Link formulir booking serambi tanpa login"
                    class="flex-1 min-h-11 px-3 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-canvas)] font-mono text-sm"
                >
                <x-ui.button
                    type="button"
                    size="sm"
                    variant="secondary"
                    x-on:click="if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(bookingUrl); } else { const ta = document.createElement('textarea'); ta.value = bookingUrl; ta.style.position = 'fixed'; ta.style.opacity = '0'; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); } copied = true; setTimeout(() => copied = false, 2500)"
                >
                    <span x-text="copied ? 'Link Tersalin!' : 'Salin Link'">Salin Link</span>
                </x-ui.button>
            </div>

            @if ($canManage)
                <form method="POST" action="{{ route('admin.serambi-bookings.settings.update') }}" class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-[var(--color-border-subtle)]">
                    @csrf
                    @method('PUT')
                    <div class="flex flex-wrap gap-4">
                        <label class="inline-flex items-center gap-2 text-sm font-bold cursor-pointer">
                            <input type="hidden" name="serambi_public_booking_enabled" value="0">
                            <input type="checkbox" name="serambi_public_booking_enabled" value="1" @checked($publicBookingEnabled) class="w-4 h-4 accent-[var(--color-brand-primary)]">
                            <span>Buka form booking publik</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-sm font-bold cursor-pointer">
                            <input type="hidden" name="serambi_auto_approve_public" value="0">
                            <input type="checkbox" name="serambi_auto_approve_public" value="1" @checked($autoApprovePublic) class="w-4 h-4 accent-[var(--color-brand-primary)]">
                            <span>Langsung disetujui &amp; tampil sesuai tanggal tayang</span>
                        </label>
                    </div>
                    <x-ui.button type="submit" size="sm" variant="secondary">Simpan Opsi</x-ui.button>
                </form>
            @endif
        </div>
    </div>

    {{-- Manual Admin Booking Creation --}}
    @if ($canManage)
        <x-admin.form-section title="Tambah Jadwal Booking Serambi (Admin)" description="Input langsung dari panel Takmir (otomatis berstatus Disetujui).">
            <form method="POST" action="{{ route('admin.serambi-bookings.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                @csrf
                <div class="lg:col-span-2">
                    <x-ui.input name="event_name" label="Nama Kegiatan / Rapat" placeholder="Contoh: Rapat Koordinasi Pengurus RW 06" required />
                </div>
                <x-ui.select name="category" label="Kategori" :options="collect($categories)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" required />
                <x-ui.select name="area_name" label="Area Serambi" :options="array_combine($areas, $areas)" required />
                <x-ui.input name="organizer_name" label="Penyelenggara / Instansi" placeholder="Contoh: Pengurus RT 14 / Remaja Masjid" required />
                <x-ui.input name="contact_name" label="Nama Penanggung Jawab (PIC)" required />
                <x-ui.input name="contact_phone" label="No. HP / WhatsApp (Tampil di TV)" placeholder="0812xxxxxxxx" required />
                <x-ui.input name="estimated_participants" label="Perkiraan Peserta (Opsional)" type="number" min="1" max="2000" />
                <x-ui.input name="booking_date" label="Tanggal Pemakaian" type="date" :value="now($tz)->format('Y-m-d')" required />
                <x-ui.input name="display_from_date" label="Mulai Tampil di TV Tanggal" type="date" :value="now($tz)->format('Y-m-d')" help="Kosongkan = tampil mulai tanggal acara." />
                <x-ui.input name="start_time" label="Jam Mulai" type="time" value="19:30" required />
                <x-ui.input name="end_time" label="Jam Selesai" type="time" value="21:00" required />
                <div class="md:col-span-2 lg:col-span-3">
                    <x-ui.input name="notes" label="Keterangan / Catatan (Opsional)" maxlength="500" />
                </div>
                <div class="flex justify-end">
                    <x-ui.button type="submit" icon="plus" class="w-full">Simpan Booking</x-ui.button>
                </div>
            </form>
        </x-admin.form-section>
    @endif

    {{-- Status Filter Tabs --}}
    <div class="flex flex-wrap gap-2">
        @foreach ([
            '' => 'Semua ('.$counts['all'].')',
            'approved' => 'Disetujui ('.$counts['approved'].')',
            'pending' => 'Menunggu ('.$counts['pending'].')',
            'rejected' => 'Ditolak/Batal ('.$counts['rejected'].')',
        ] as $stKey => $stLabel)
            <a
                href="{{ route('admin.serambi-bookings.index', $stKey !== '' ? ['status' => $stKey] : []) }}"
                @class([
                    'min-h-10 px-4 inline-flex items-center rounded-[var(--radius-md)] border font-bold text-sm',
                    'bg-[var(--color-brand-primary)] text-white border-[var(--color-brand-primary)]' => $activeStatus === $stKey,
                    'bg-[var(--color-surface)] text-[var(--color-ink-primary)] border-[var(--color-border-strong)]' => $activeStatus !== $stKey,
                ])
            >{{ $stLabel }}</a>
        @endforeach
    </div>

    {{-- Bookings Table --}}
    <x-ui.data-table
        caption="Daftar booking Serambi Masjid"
        :isEmpty="$bookings->isEmpty()"
        emptyTitle="Belum ada jadwal booking serambi"
        emptyDescription="Bagikan link form publik atau tambahkan jadwal booking secara manual."
    >
        <x-slot:head>
            <tr>
                <th colspan="5" class="p-0">
                    <div class="grid grid-cols-12">
                        <div class="col-span-3 px-4 py-3">Kegiatan &amp; Area</div>
                        <div class="col-span-2 px-4 py-3">Penyelenggara &amp; WA</div>
                        <div class="col-span-3 px-4 py-3">Jadwal &amp; Tayang TV</div>
                        <div class="col-span-1 px-4 py-3">Status</div>
                        <div class="col-span-3 px-4 py-3">Tindakan</div>
                    </div>
                </th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($bookings as $b)
                <tr x-data="{ editing: false }">
                    <td colspan="5" class="p-0">
                        <div class="grid grid-cols-12 items-start">
                            <div class="col-span-3 px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="text-xs font-mono font-bold px-2 py-0.5 rounded bg-[var(--color-surface-subtle)]">{{ $b->booking_code }}</span>
                                    <x-ui.badge status="info" :label="$b->category->label()" />
                                </div>
                                <p class="font-bold">{{ $b->event_name }}</p>
                                <p class="text-xs text-[var(--color-ink-muted)]">{{ $b->area_name }} @if ($b->notes) · {{ $b->notes }} @endif</p>
                            </div>
                            <div class="col-span-2 px-4 py-3 text-sm">
                                <p class="font-bold">{{ $b->organizer_name }}</p>
                                <p class="text-[var(--color-ink-secondary)]">CP: {{ $b->contact_name }}</p>
                                <p class="font-mono font-bold text-[var(--color-brand-primary)]">{{ $b->contact_phone }}</p>
                            </div>
                            <div class="col-span-3 px-4 py-3 text-sm">
                                <p class="font-bold">{{ $b->booking_date->translatedFormat('l, d M Y') }}</p>
                                <p class="tabular-nums font-semibold text-[var(--color-brand-primary)]">
                                    {{ $b->starts_at->setTimezone($tz)->format('H:i') }} – {{ $b->ends_at->setTimezone($tz)->format('H:i') }} {{ $tzAbbr }}
                                </p>
                                <p class="text-xs text-[var(--color-ink-muted)]">
                                    Tampil di TV mulai: <strong>{{ $b->display_from_date->translatedFormat('d M Y') }}</strong>
                                </p>
                            </div>
                            <div class="col-span-1 px-4 py-3 space-y-1">
                                <div><x-ui.badge :status="$b->status->value" /></div>
                                @if ($b->status === \App\Enums\SerambiBookingStatus::Approved)
                                    <div>
                                        <x-ui.badge :status="$b->show_on_tv ? 'visible' : 'hidden'" :label="$b->show_on_tv ? 'Aktif TV' : 'Sembunyi'" />
                                    </div>
                                @endif
                            </div>
                            <div class="col-span-3 px-4 py-3">
                                @if ($canManage)
                                    <div class="flex flex-wrap gap-1.5">
                                        @if ($b->status !== \App\Enums\SerambiBookingStatus::Approved)
                                            <form method="POST" action="{{ route('admin.serambi-bookings.approve', $b) }}">
                                                @csrf
                                                <x-ui.button type="submit" size="sm">Setujui</x-ui.button>
                                            </form>
                                        @endif
                                        @if ($b->status === \App\Enums\SerambiBookingStatus::Approved)
                                            <form method="POST" action="{{ route('admin.serambi-bookings.toggle-tv', $b) }}">
                                                @csrf
                                                <x-ui.button type="submit" size="sm" variant="secondary">
                                                    {{ $b->show_on_tv ? 'Sembunyikan' : 'Tampilkan' }}
                                                </x-ui.button>
                                            </form>
                                        @endif
                                        <x-ui.button type="button" size="sm" variant="subtle" @click="editing = !editing">
                                            <span x-text="editing ? 'Tutup' : 'Ubah'">Ubah</span>
                                        </x-ui.button>
                                        @if ($b->status === \App\Enums\SerambiBookingStatus::Approved)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.serambi-bookings.reject', $b) }}"
                                                data-confirm-title="Batalkan Booking Serambi?"
                                                data-confirm-message="Batalkan booking {{ $b->event_name }}? Jadwal ini akan dihapus dari tayangan TV."
                                                data-confirm-button="Ya, Batalkan"
                                                data-confirm-tone="warning"
                                            >
                                                @csrf
                                                <x-ui.button type="submit" size="sm" variant="secondary">Batalkan</x-ui.button>
                                            </form>
                                        @endif
                                        <form
                                            method="POST"
                                            action="{{ route('admin.serambi-bookings.destroy', $b) }}"
                                            data-confirm-title="Hapus Permanen Booking?"
                                            data-confirm-message="Hapus permanen booking {{ $b->event_name }}?"
                                            data-confirm-button="Ya, Hapus"
                                            data-confirm-tone="danger"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if ($canManage)
                            <form
                                x-show="editing"
                                x-cloak
                                method="POST"
                                action="{{ route('admin.serambi-bookings.update', $b) }}"
                                class="grid grid-cols-1 md:grid-cols-4 gap-3 p-4 bg-[var(--color-surface-subtle)]/50 border-t border-[var(--color-border-subtle)]"
                            >
                                @csrf
                                @method('PUT')
                                <div class="md:col-span-2">
                                    <x-ui.input name="event_name" label="Nama Kegiatan" :value="$b->event_name" required />
                                </div>
                                <x-ui.select name="category" label="Kategori" :value="$b->category->value" :options="collect($categories)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" required />
                                <x-ui.select name="area_name" label="Area Serambi" :value="$b->area_name" :options="array_combine($areas, $areas)" required />
                                <x-ui.input name="organizer_name" label="Penyelenggara" :value="$b->organizer_name" required />
                                <x-ui.input name="contact_name" label="Nama PIC" :value="$b->contact_name" required />
                                <x-ui.input name="contact_phone" label="No. HP / WA" :value="$b->contact_phone" required />
                                <x-ui.select name="status" label="Status" :value="$b->status->value" :options="collect(\App\Enums\SerambiBookingStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" required />
                                <x-ui.input name="booking_date" label="Tanggal Acara" type="date" :value="$b->booking_date->format('Y-m-d')" required />
                                <x-ui.input name="display_from_date" label="Mulai Tampil TV" type="date" :value="$b->display_from_date->format('Y-m-d')" required />
                                <x-ui.input name="start_time" label="Jam Mulai" type="time" :value="$b->starts_at->setTimezone($tz)->format('H:i')" required />
                                <x-ui.input name="end_time" label="Jam Selesai" type="time" :value="$b->ends_at->setTimezone($tz)->format('H:i')" required />
                                <div class="md:col-span-3">
                                    <x-ui.input name="notes" label="Catatan" :value="$b->notes" maxlength="500" />
                                </div>
                                <div class="flex items-end justify-end gap-2">
                                    <input type="hidden" name="show_on_tv" value="{{ $b->show_on_tv ? '1' : '0' }}">
                                    <x-ui.button type="button" size="sm" variant="secondary" @click="editing = false">Batal</x-ui.button>
                                    <x-ui.button type="submit" size="sm">Simpan</x-ui.button>
                                </div>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($bookings as $b)
                <div class="admin-card space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="text-xs font-mono font-bold text-[var(--color-ink-muted)]">{{ $b->booking_code }} · {{ $b->category->label() }}</span>
                            <p class="font-bold text-base">{{ $b->event_name }}</p>
                        </div>
                        <x-ui.badge :status="$b->status->value" />
                    </div>
                    <p class="text-sm font-bold text-[var(--color-brand-primary)]">
                        {{ $b->booking_date->translatedFormat('l, d M Y') }} · {{ $b->starts_at->setTimezone($tz)->format('H:i') }} – {{ $b->ends_at->setTimezone($tz)->format('H:i') }} {{ $tzAbbr }}
                    </p>
                    <p class="text-sm">{{ $b->area_name }} · {{ $b->organizer_name }}</p>
                    <p class="text-sm">CP/WA: <strong>{{ $b->contact_name }} ({{ $b->contact_phone }})</strong></p>
                    <p class="text-xs text-[var(--color-ink-muted)]">Tampil di TV mulai: {{ $b->display_from_date->translatedFormat('d M Y') }}</p>
                    @if ($canManage)
                        <div class="flex flex-wrap gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                            @if ($b->status !== \App\Enums\SerambiBookingStatus::Approved)
                                <form method="POST" action="{{ route('admin.serambi-bookings.approve', $b) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm">Setujui</x-ui.button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.serambi-bookings.toggle-tv', $b) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm" variant="secondary">{{ $b->show_on_tv ? 'Sembunyikan' : 'Tampilkan' }}</x-ui.button>
                                </form>
                            @endif
                            <form
                                method="POST"
                                action="{{ route('admin.serambi-bookings.destroy', $b) }}"
                                data-confirm-title="Hapus Permanen Booking?"
                                data-confirm-message="Hapus permanen booking {{ $b->event_name }}?"
                                data-confirm-button="Ya, Hapus"
                                data-confirm-tone="danger"
                            >
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="sm" variant="danger">Hapus</x-ui.button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $bookings->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

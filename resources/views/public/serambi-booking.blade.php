@php
    $tzAbbr = \App\Support\MosqueTimezone::abbreviation($tz);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Booking Serambi Masjid — {{ $mosque->name }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/svg/logo-masjid.svg') }}">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[var(--color-canvas)] text-[var(--color-ink-primary)] min-h-svh flex flex-col">
    <header class="bg-[var(--color-surface)] border-b border-[var(--color-border-subtle)] py-4 px-4">
        <div class="max-w-5xl mx-auto flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <x-mosque-logo class="w-11 h-11 shrink-0 text-[var(--color-brand-primary)]" />
                <div class="min-w-0">
                    <h1 class="font-bold text-lg leading-tight truncate">{{ $mosque->name }}</h1>
                    <p class="text-sm text-[var(--color-ink-muted)] truncate">{{ $mosque->short_address }}</p>
                </div>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-[var(--color-surface-subtle)] text-[var(--color-brand-primary)] border border-[var(--color-border-subtle)]">
                Formulir Booking Serambi (Tanpa Login)
            </span>
        </div>
    </header>

    <main class="flex-1 w-full max-w-5xl mx-auto px-4 py-6 space-y-6">
        @if (session('status'))
            <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
        @endif

        @if (session('error'))
            <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert>
        @endif

        @if ($errors->any())
            <x-ui.alert tone="danger" title="Mohon periksa kembali isian formulir Anda">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if (! $publicEnabled)
            <div class="admin-card text-center py-10 space-y-3">
                <h2 class="text-xl font-bold">Formulir Booking Publik Sedang Ditutup</h2>
                <p class="text-[var(--color-ink-secondary)]">
                    Untuk sementara pengajuan peminjaman Serambi Masjid dapat menghubungi langsung Takmir Masjid
                    @if ($mosque->contact_phone) di <strong>{{ $mosque->contact_phone }}</strong> @endif.
                </p>
            </div>
        @else
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                {{-- Left Column: 2-Step Booking Form with Mandatory Review & Confirmation --}}
                <div
                    class="lg:col-span-8 admin-card space-y-5"
                    x-data="{
                        step: {{ $errors->has('confirm_reviewed') || $errors->has('confirm_definite') ? 2 : 1 }},
                        form: {
                            event_name: @js(old('event_name', '')),
                            category: @js(old('category', 'rapat')),
                            organizer_name: @js(old('organizer_name', '')),
                            contact_name: @js(old('contact_name', '')),
                            contact_phone: @js(old('contact_phone', '')),
                            area_name: @js(old('area_name', 'Serambi Masjid')),
                            booking_date: @js(old('booking_date', $todayLocal)),
                            display_from_date: @js(old('display_from_date', $todayLocal)),
                            start_time: @js(old('start_time', '19:30')),
                            end_time: @js(old('end_time', '21:00')),
                            estimated_participants: @js(old('estimated_participants', '')),
                            notes: @js(old('notes', '')),
                        },
                        categoryLabels: @js(collect($categories)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                        confirmReviewed: false,
                        confirmDefinite: false,
                        stepError: '',
                        goToReview() {
                            this.stepError = '';
                            if (!this.form.event_name.trim() || !this.form.organizer_name.trim() || !this.form.contact_name.trim() || !this.form.contact_phone.trim() || !this.form.booking_date || !this.form.start_time || !this.form.end_time) {
                                this.stepError = 'Mohon lengkapi semua kolom wajib bertanda bintang (*) terlebih dahulu.';
                                return;
                            }
                            if (this.form.end_time <= this.form.start_time) {
                                this.stepError = 'Jam selesai harus lebih lambat dari jam mulai.';
                                return;
                            }
                            if (this.form.display_from_date && this.form.display_from_date > this.form.booking_date) {
                                this.stepError = 'Tanggal mulai tampil di TV tidak boleh lebih lambat dari tanggal acara.';
                                return;
                            }
                            this.step = 2;
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                        }
                    }"
                >
                    <div class="space-y-1 border-b border-[var(--color-border-subtle)] pb-4">
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-[var(--color-brand-primary)]">
                            <span x-text="step === 1 ? 'Langkah 1 dari 2 — Isi Data Booking' : 'Langkah 2 dari 2 — Pengecekan Ulang & Konfirmasi'"></span>
                        </div>
                        <h2 class="text-xl font-bold">Formulir Peminjaman / Booking Serambi Masjid</h2>
                        <p class="text-sm text-[var(--color-ink-secondary)]">
                            Untuk keperluan rapat, pertemuan warga, pengajian, atau musyawarah.
                            @if ($autoApprove)
                                Booking yang dikirim akan <strong>otomatis dijadwalkan &amp; tampil di layar TV masjid</strong> sesuai tanggal tayang yang Anda tentukan.
                            @else
                                Pengajuan booking akan <strong>diperiksa dan disetujui terlebih dahulu oleh Takmir Masjid</strong> sebelum ditampilkan di layar TV masjid.
                            @endif
                        </p>
                    </div>

                    <div x-show="stepError !== ''" x-cloak class="p-3 rounded-[var(--radius-md)] bg-[var(--color-danger-bg)] text-[var(--color-danger-fg)] border border-[var(--color-danger-fg)]/30 text-sm font-bold" x-text="stepError"></div>

                    <form
                        method="POST"
                        action="{{ route('serambi-booking.store') }}"
                        @keydown.enter="if (step === 1 && $event.target.tagName !== 'TEXTAREA') { $event.preventDefault(); goToReview(); }"
                        class="space-y-5"
                    >
                        @csrf
                        {{-- Honeypot field (must remain empty) --}}
                        <div class="hidden" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        {{-- STEP 1: Input Form --}}
                        <div x-show="step === 1" class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="md:col-span-2 flex flex-col gap-1.5">
                                    <label for="event_name" class="text-[15px] font-bold">Nama Kegiatan / Acara <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <input id="event_name" name="event_name" type="text" x-model="form.event_name" required maxlength="160" placeholder="Contoh: Rapat Koordinasi Pengurus RT 14" class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="category" class="text-[15px] font-bold">Jenis Kegiatan <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <select id="category" name="category" x-model="form.category" required class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                        @foreach ($categories as $cat)
                                            <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="area_name" class="text-[15px] font-bold">Area Serambi <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <select id="area_name" name="area_name" x-model="form.area_name" required class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                        @foreach ($areas as $area)
                                            <option value="{{ $area }}">{{ $area }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="md:col-span-2 flex flex-col gap-1.5">
                                    <label for="organizer_name" class="text-[15px] font-bold">Penyelenggara / Kelompok / Instansi <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <input id="organizer_name" name="organizer_name" type="text" x-model="form.organizer_name" required maxlength="160" placeholder="Contoh: Pengurus RW 06 Karangkajen / Ibu-Ibu PKK" class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="contact_name" class="text-[15px] font-bold">Nama Penanggung Jawab (PIC) <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <input id="contact_name" name="contact_name" type="text" x-model="form.contact_name" required maxlength="120" placeholder="Contoh: Bpk. Budi Santoso" class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="contact_phone" class="text-[15px] font-bold">Nomor HP / WhatsApp <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <input id="contact_phone" name="contact_phone" type="tel" x-model="form.contact_phone" required maxlength="32" placeholder="0812-3456-7890" class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                    <p class="text-xs text-[var(--color-ink-muted)]">Nomor WA akan ditampilkan pada layar TV masjid agar memudahkan koordinasi jamaah/panitia.</p>
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="booking_date" class="text-[15px] font-bold">Tanggal Pemakaian <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <input id="booking_date" name="booking_date" type="date" min="{{ $todayLocal }}" x-model="form.booking_date" @change="if (!form.display_from_date || form.display_from_date > form.booking_date) form.display_from_date = form.booking_date" required class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="display_from_date" class="text-[15px] font-bold">Mulai Tampil di Layar TV Tanggal</label>
                                    <input id="display_from_date" name="display_from_date" type="date" :max="form.booking_date" x-model="form.display_from_date" class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                    <p class="text-xs text-[var(--color-ink-muted)]">Slide tidak akan tampil di TV sebelum tanggal ini, dan otomatis hilang setelah acara selesai.</p>
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="start_time" class="text-[15px] font-bold">Jam Mulai <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <input id="start_time" name="start_time" type="time" x-model="form.start_time" required class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="end_time" class="text-[15px] font-bold">Jam Selesai <span class="text-[var(--color-danger-fg)]">*</span></label>
                                    <input id="end_time" name="end_time" type="time" x-model="form.end_time" required class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="estimated_participants" class="text-[15px] font-bold">Perkiraan Jumlah Peserta (Opsional)</label>
                                    <input id="estimated_participants" name="estimated_participants" type="number" min="1" max="2000" x-model="form.estimated_participants" placeholder="Contoh: 30" class="min-h-11 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                                </div>

                                <div class="md:col-span-2 flex flex-col gap-1.5">
                                    <label for="notes" class="text-[15px] font-bold">Keterangan / Kebutuhan Tambahan (Opsional)</label>
                                    <textarea id="notes" name="notes" rows="3" maxlength="500" x-model="form.notes" placeholder="Contoh: Mohon izin penggunaan sound system/mikrofon serambi." class="p-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]"></textarea>
                                </div>
                            </div>

                            <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                                <x-ui.button type="button" @click="goToReview()">Periksa Ulang &amp; Konfirmasi Booking →</x-ui.button>
                            </div>
                        </div>

                        {{-- STEP 2: Mandatory Review & Re-Check Screen --}}
                        <div x-show="step === 2" x-cloak class="space-y-5">
                            <x-ui.alert tone="warning" title="Mohon Baca Ulang & Pastikan Seluruh Data Sudah Benar">
                                @if ($autoApprove)
                                    Data yang Anda kirim akan langsung tercatat dan ditampilkan pada Layar TV Informasi Masjid. Pastikan tanggal, jam, area, dan nomor WhatsApp sudah benar dan kegiatan sudah pasti dilaksanakan.
                                @else
                                    Data yang Anda kirim akan masuk ke antrean persetujuan Takmir Masjid dan ditampilkan di Layar TV setelah disetujui. Pastikan tanggal, jam, area, dan nomor WhatsApp sudah benar dan kegiatan sudah pasti dilaksanakan.
                                @endif
                            </x-ui.alert>

                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-strong)] text-[15px]">
                                <div class="sm:col-span-2">
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Nama Kegiatan</dt>
                                    <dd class="font-bold text-lg" x-text="form.event_name"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Jenis Kegiatan</dt>
                                    <dd class="font-bold" x-text="categoryLabels[form.category] || form.category"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Area Serambi</dt>
                                    <dd class="font-bold" x-text="form.area_name"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Penyelenggara</dt>
                                    <dd class="font-bold" x-text="form.organizer_name"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Penanggung Jawab &amp; No. WA (Tampil di TV)</dt>
                                    <dd class="font-bold" x-text="form.contact_name + ' — ' + form.contact_phone"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Tanggal &amp; Jam Pemakaian</dt>
                                    <dd class="font-bold text-[var(--color-brand-primary)]" x-text="form.booking_date + ' · ' + form.start_time + ' – ' + form.end_time + ' ' + @js($tzAbbr)"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Mulai Tampil di TV</dt>
                                    <dd class="font-bold" x-text="form.display_from_date || form.booking_date"></dd>
                                </div>
                                <div class="sm:col-span-2" x-show="form.notes">
                                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Keterangan</dt>
                                    <dd x-text="form.notes"></dd>
                                </div>
                            </dl>

                            <div class="space-y-3">
                                <label class="flex items-start gap-3 p-3.5 rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] cursor-pointer">
                                    <input type="checkbox" name="confirm_reviewed" value="1" x-model="confirmReviewed" :required="step === 2" class="mt-0.5 w-5 h-5 shrink-0 accent-[var(--color-brand-primary)]">
                                    <span class="text-sm font-bold">
                                        Saya telah membaca ulang dan memastikan seluruh data booking (nama kegiatan, tanggal, jam, area, dan nomor WhatsApp) sudah benar.
                                    </span>
                                </label>

                                <label class="flex items-start gap-3 p-3.5 rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] cursor-pointer">
                                    <input type="checkbox" name="confirm_definite" value="1" x-model="confirmDefinite" :required="step === 2" class="mt-0.5 w-5 h-5 shrink-0 accent-[var(--color-brand-primary)]">
                                    <span class="text-sm font-bold">
                                        Saya memastikan kegiatan ini sudah fix / pasti akan menggunakan Serambi Masjid pada jadwal tersebut.
                                    </span>
                                </label>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                                <x-ui.button type="button" variant="secondary" @click="step = 1">← Kembali &amp; Perbaiki Data</x-ui.button>
                                <x-ui.button type="submit" icon="check" x-bind:disabled="!confirmReviewed || !confirmDefinite">
                                    Ya, Data Sudah Fix &amp; Kirim Booking
                                </x-ui.button>
                            </div>
                        </div>
                    </form>
                </div>

                {{-- Right Column: Existing Approved Bookings (Prevent Double-Booking) --}}
                <aside class="lg:col-span-4 admin-card space-y-4">
                    <div>
                        <h3 class="font-bold text-base">Jadwal Serambi yang Sudah Terbooked</h3>
                        <p class="text-xs text-[var(--color-ink-muted)]">Periksa daftar berikut agar jam yang Anda pilih tidak bentrok.</p>
                    </div>

                    <div class="divide-y divide-[var(--color-border-subtle)] border border-[var(--color-border-subtle)] rounded-[var(--radius-md)]">
                        @forelse ($upcomingBooked as $item)
                            <div class="p-3 space-y-1 text-sm">
                                <p class="font-bold text-[var(--color-brand-primary)]">
                                    {{ $item->booking_date->translatedFormat('l, d M Y') }}
                                </p>
                                <p class="font-bold tabular-nums">
                                    {{ $item->starts_at->setTimezone($tz)->format('H:i') }} – {{ $item->ends_at->setTimezone($tz)->format('H:i') }} {{ $tzAbbr }} · {{ $item->area_name }}
                                </p>
                                <p class="font-semibold">{{ $item->event_name }}</p>
                                <p class="text-xs text-[var(--color-ink-secondary)]">{{ $item->organizer_name }} · WA: {{ $item->contact_phone }}</p>
                            </div>
                        @empty
                            <p class="p-4 text-sm text-[var(--color-ink-muted)]">Belum ada jadwal booking serambi mendatang.</p>
                        @endforelse
                    </div>
                </aside>
            </div>
        @endif
    </main>
</body>
</html>

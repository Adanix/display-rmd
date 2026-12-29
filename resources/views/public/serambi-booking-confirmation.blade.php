@php
    $tzAbbr = \App\Support\MosqueTimezone::abbreviation($tz);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Konfirmasi Booking Serambi — {{ $mosque->name }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/svg/logo-masjid.svg') }}">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[var(--color-canvas)] text-[var(--color-ink-primary)] min-h-svh flex flex-col">
    <main class="flex-1 flex items-center justify-center px-4 py-10">
        <div class="w-full max-w-2xl admin-card space-y-6">
            <div class="text-center space-y-2">
                <span class="inline-flex w-14 h-14 rounded-full bg-[var(--color-success-bg)] text-[var(--color-success-fg)] items-center justify-center">
                    <x-ui.icon name="check" class="w-8 h-8" />
                </span>
                <h1 class="text-2xl font-bold">Booking Serambi Masjid Tercatat</h1>
                <p class="text-sm text-[var(--color-ink-secondary)]">{{ $mosque->name }}</p>
                <div class="pt-1">
                    <span class="inline-block font-mono text-lg font-bold px-4 py-1.5 rounded-[var(--radius-md)] bg-[var(--color-surface-subtle)] border border-[var(--color-border-strong)]">
                        {{ $booking->booking_code }}
                    </span>
                </div>
            </div>

            @if ($booking->status === \App\Enums\SerambiBookingStatus::Approved)
                <x-ui.alert tone="success" title="Status: Disetujui &amp; Terjadwal Otomatis">
                    Informasi pemakaian serambi akan otomatis tampil di layar TV masjid mulai tanggal
                    <strong>{{ $booking->display_from_date->translatedFormat('l, d F Y') }}</strong>
                    hingga acara selesai pukul <strong>{{ $booking->ends_at->setTimezone($tz)->format('H:i') }} {{ $tzAbbr }}</strong>.
                </x-ui.alert>
            @else
                <x-ui.alert tone="warning" title="Status: Menunggu Konfirmasi Takmir">
                    Permohonan Anda telah diterima. Informasi akan tampil di layar TV setelah dikonfirmasi oleh Takmir Masjid.
                </x-ui.alert>
            @endif

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] text-[15px]">
                <div class="sm:col-span-2">
                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Nama Kegiatan</dt>
                    <dd class="font-bold text-lg">{{ $booking->event_name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Jenis &amp; Area</dt>
                    <dd class="font-bold">{{ $booking->category->label() }} · {{ $booking->area_name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Penyelenggara</dt>
                    <dd class="font-bold">{{ $booking->organizer_name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Tanggal &amp; Jam</dt>
                    <dd class="font-bold text-[var(--color-brand-primary)]">
                        {{ $booking->booking_date->translatedFormat('l, d F Y') }}<br>
                        {{ $booking->starts_at->setTimezone($tz)->format('H:i') }} – {{ $booking->ends_at->setTimezone($tz)->format('H:i') }} {{ $tzAbbr }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Penanggung Jawab &amp; No. WA</dt>
                    <dd class="font-bold">{{ $booking->contact_name }}<br>{{ $booking->contact_phone }}</dd>
                </div>
                @if ($booking->notes)
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-bold uppercase text-[var(--color-ink-muted)]">Catatan</dt>
                        <dd>{{ $booking->notes }}</dd>
                    </div>
                @endif
            </dl>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                <x-ui.button variant="secondary" :href="route('serambi-booking.create')">Buat Booking Lainnya</x-ui.button>
                <p class="text-xs text-[var(--color-ink-muted)]">
                    Perlu pembatalan/perubahan? Hubungi Takmir {{ $mosque->contact_phone ? '('.$mosque->contact_phone.')' : '' }} dengan menyebutkan kode <strong>{{ $booking->booking_code }}</strong>.
                </p>
            </div>
        </div>
    </main>
</body>
</html>

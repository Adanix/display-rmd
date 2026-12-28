@extends('layouts.tv')

@section('title', 'Pemasangan Perangkat TV — MDIS Masjid')

@section('content')
    <main class="min-h-screen w-full flex items-center justify-center p-6 bg-[var(--color-canvas)]">
        <div class="w-full max-w-xl bg-[var(--color-surface)] border-2 border-[var(--color-border-strong)] rounded-2xl p-8 space-y-6">
            <div class="space-y-2 text-center">
                <p class="text-sm font-bold text-[var(--color-brand-primary)]">MDIS MASJID DISPLAY</p>
                <h1 class="text-3xl font-bold text-[var(--color-ink-primary)]">Pemasangan Layar TV</h1>
                <p class="text-base text-[var(--color-ink-secondary)]">
                    Masukkan kode pemasangan 8 digit sekali pakai yang dibuat dari Dasbor Admin (menu Perangkat TV).
                </p>
            </div>

            @if ($errors->any())
                <div role="alert" class="p-4 rounded-xl bg-[var(--color-danger-light)] border border-[var(--color-danger-fg)]/40 text-[var(--color-danger-fg)] font-bold text-base">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('tv.pair.store') }}" class="space-y-5" id="tvPairForm">
                @csrf
                <input type="hidden" name="resolution" id="tvResolutionInput" value="">

                <div class="space-y-2">
                    <label for="pairing_code" class="block text-base font-bold text-[var(--color-ink-primary)]">
                        Kode Pemasangan 8 Digit
                    </label>
                    <input
                        id="pairing_code"
                        name="pairing_code"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]{8}"
                        maxlength="8"
                        required
                        autofocus
                        autocomplete="one-time-code"
                        placeholder="00000000"
                        class="w-full min-h-16 px-4 text-center font-mono text-3xl font-bold tracking-[0.35em] border-2 border-[var(--color-border-strong)] rounded-xl bg-[var(--color-canvas)] focus:border-[var(--color-brand-primary)]"
                    >
                </div>

                <div class="space-y-2">
                    <label for="device_name" class="block text-base font-bold text-[var(--color-ink-primary)]">
                        Nama Lokasi TV (Opsional)
                    </label>
                    <input
                        id="device_name"
                        name="device_name"
                        type="text"
                        maxlength="120"
                        placeholder="Contoh: TV Ruang Sholat Utama"
                        class="w-full min-h-14 px-4 text-lg border-2 border-[var(--color-border-strong)] rounded-xl bg-[var(--color-canvas)] text-[var(--color-ink-primary)]"
                    >
                </div>

                <button
                    type="submit"
                    class="w-full min-h-14 rounded-xl bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] text-xl font-bold hover:bg-[var(--color-brand-hover)] transition-colors cursor-pointer"
                >
                    Hubungkan Layar TV
                </button>
            </form>

            <p class="text-center text-sm text-[var(--color-ink-muted)]">
                Layar TV beroperasi dalam mode baca-saja tanpa akun administrator.
            </p>
        </div>
    </main>

    <script>
        (function () {
            var resInput = document.getElementById('tvResolutionInput');
            if (resInput) {
                resInput.value = window.screen.width + 'x' + window.screen.height;
            }
        })();
    </script>
@endsection

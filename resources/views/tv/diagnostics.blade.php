@extends('layouts.tv')

@section('title', 'Diagnostik Perangkat TV — '.$mosque->name)

@section('content')
    <main class="min-h-screen w-full p-8 bg-[var(--color-canvas)] overflow-y-auto">
        <div class="max-w-4xl mx-auto bg-[var(--color-surface)] border-2 border-[var(--color-border-strong)] rounded-2xl p-8 space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-[var(--color-border-subtle)]">
                <div>
                    <p class="text-sm font-bold text-[var(--color-brand-primary)]">DIAGNOSTIK PERANGKAT TV (MODE BACA-SAJA)</p>
                    <h1 class="text-3xl font-bold text-[var(--color-ink-primary)]">{{ $device->name }}</h1>
                </div>
                <a href="{{ route('tv.player') }}" class="min-h-12 px-5 inline-flex items-center rounded-xl bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] hover:bg-[var(--color-brand-hover)] font-bold text-lg">
                    Kembali ke Layar TV
                </a>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-base">
                <div class="p-4 rounded-xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Identitas Perangkat (Akhiran)</dt>
                    <dd class="font-mono font-bold text-xl">...{{ $deviceSuffix }}</dd>
                </div>
                <div class="p-4 rounded-xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Versi Aplikasi & Resolusi</dt>
                    <dd class="font-bold text-xl" id="diagResolution">v{{ config('masjid.app_version', '1.0.0') }}</dd>
                </div>
                <div class="p-4 rounded-xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Status Jaringan & Snapshot Terakhir</dt>
                    <dd class="font-bold text-lg" id="diagNetwork">{{ $device->last_snapshot_version ?? '-' }}</dd>
                </div>
                <div class="p-4 rounded-xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)]">
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Selisih Jam Server & Penyimpanan Lokal</dt>
                    <dd class="font-bold text-lg" id="diagStorage">{{ $device->clock_offset_ms !== null ? $device->clock_offset_ms.' ms' : 'Menunggu sinkronisasi' }}</dd>
                </div>
                <div class="p-4 rounded-xl bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] sm:col-span-2">
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Peringatan Terakhir (Teredaksi)</dt>
                    <dd class="font-bold text-base">{{ $device->last_error_code ? $device->last_error_code.' — '.$device->last_error_message : 'Tidak ada kesalahan tercatat.' }}</dd>
                </div>
            </dl>

            <div class="p-5 rounded-xl bg-[var(--color-surface-subtle)] border border-[var(--color-brand-primary)] space-y-3">
                <h2 class="text-xl font-bold">Komisioning & Uji Audio Adzan</h2>
                <p class="text-base text-[var(--color-ink-secondary)]">
                    Klik tombol di bawah pada perangkat TV saat pemasangan agar browser mengizinkan pemutaran audio otomatis saat masuk waktu sholat.
                </p>
                <div class="flex flex-wrap items-center gap-4">
                    <button id="diagAudioTestBtn" type="button" class="min-h-14 px-6 rounded-xl bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] hover:bg-[var(--color-brand-hover)] font-bold text-lg cursor-pointer">
                        Uji & Aktifkan Audio TV
                    </button>
                    <span id="diagAudioResult" class="font-bold text-base text-[var(--color-ink-primary)]">
                        Status server: {{ $device->audio_unlocked ? 'Audio Siap' : 'Belum Diuji' }}
                    </span>
                </div>
            </div>
        </div>
    </main>

    <script>
        (async function () {
            var appVersion = @js((string) config('masjid.app_version', '1.0.0'));
            var lastSnapshotVersion = @js((string) ($device->last_snapshot_version ?? '-'));
            var heartbeatUrl = @js(route('tv.api.heartbeat'));

            var resEl = document.getElementById('diagResolution');
            if (resEl) {
                resEl.textContent = 'v' + appVersion + ' · ' + window.innerWidth + 'x' + window.innerHeight + ' (' + window.screen.width + 'x' + window.screen.height + ')';
            }

            var netEl = document.getElementById('diagNetwork');
            if (netEl) {
                netEl.textContent = (navigator.onLine ? 'Terhubung' : 'Terputus') + ' · Versi: ' + lastSnapshotVersion;
            }

            if (navigator.storage && navigator.storage.estimate) {
                try {
                    var est = await navigator.storage.estimate();
                    var usedMb = ((est.usage || 0) / (1024 * 1024)).toFixed(1);
                    var quotaMb = ((est.quota || 0) / (1024 * 1024)).toFixed(0);
                    var stEl = document.getElementById('diagStorage');
                    if (stEl) {
                        stEl.textContent += ' · Tembolok ' + usedMb + ' MB / ' + quotaMb + ' MB';
                    }
                } catch (e) {}
            }

            var btn = document.getElementById('diagAudioTestBtn');
            var res = document.getElementById('diagAudioResult');
            if (btn) {
                btn.addEventListener('click', async function () {
                    try {
                        var AudioCtx = window.AudioContext || window.webkitAudioContext;
                        var ctx = new AudioCtx();
                        [0, 0.28].forEach(function (offset) {
                            var osc = ctx.createOscillator();
                            var gain = ctx.createGain();
                            var t0 = ctx.currentTime + offset;
                            osc.type = 'sine';
                            osc.frequency.setValueAtTime(880, t0);
                            gain.gain.setValueAtTime(0.0001, t0);
                            gain.gain.linearRampToValueAtTime(0.22, t0 + 0.015);
                            gain.gain.setValueAtTime(0.22, t0 + 0.135);
                            gain.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.16);
                            osc.connect(gain);
                            gain.connect(ctx.destination);
                            osc.start(t0);
                            osc.stop(t0 + 0.18);
                        });

                        await fetch(heartbeatUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                            body: JSON.stringify({
                                audio_unlocked: true,
                                resolution: window.screen.width + 'x' + window.screen.height,
                                app_version: appVersion
                            })
                        });
                        if (res) res.textContent = 'Audio berhasil diuji dan diaktifkan pada perangkat ini.';
                    } catch (err) {
                        if (res) res.textContent = 'Audio tidak dapat diputar oleh browser ini.';
                    }
                });
            }
        })();
    </script>
@endsection

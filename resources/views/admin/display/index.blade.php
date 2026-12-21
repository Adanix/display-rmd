@extends('layouts.admin')

@section('title', __('masjid.nav.display_overview'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.display_overview')"
        description="Pantau status tampilan TV aktif, kendali daftar putar normal, dan pesan darurat keselamatan."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">
                {{ __('masjid.actions.preview_tv') }}
            </x-ui.button>
            @if (auth()->user()->hasPermission('display.manage', $currentMosque->id))
                <form method="POST" action="{{ route('admin.display.publish') }}">
                    @csrf
                    <x-ui.button type="submit" icon="refresh">Publikasikan Versi Terbaru</x-ui.button>
                </form>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-admin.form-section title="Kendali Tampilan Normal" description="Berlaku hanya di luar mode ibadah (Adzan, Iqamah, Sholat, Khutbah Jumat).">
            <dl class="grid grid-cols-2 gap-4 text-[15px]">
                <div>
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Mode Aktif</dt>
                    <dd class="font-bold text-lg">{{ \Illuminate\Support\Facades\Lang::has('masjid.prayer_states.'.($livePayload['prayer_state']['state'] ?? 'NORMAL')) ? __('masjid.prayer_states.'.($livePayload['prayer_state']['state'] ?? 'NORMAL')) : ($livePayload['prayer_state']['state'] ?? 'Normal') }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Versi Tampilan</dt>
                    <dd class="font-bold text-lg">{{ $currentSnapshot ? 'v'.$currentSnapshot->version : '-' }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Jumlah Slide Aktif</dt>
                    <dd class="font-bold text-lg">{{ count($livePayload['playlist'] ?? []) }} slide</dd>
                </div>
                <div>
                    <dt class="text-sm font-bold text-[var(--color-ink-muted)]">Status Daftar Putar</dt>
                    <dd>
                        @if ($livePayload['display_settings']['playlist_paused'] ?? false)
                            <x-ui.badge status="warning" label="Dijeda" />
                        @else
                            <x-ui.badge status="active" label="Berjalan" />
                        @endif
                    </dd>
                </div>
            </dl>

            @if (auth()->user()->hasPermission('display.manage', $currentMosque->id))
                <div class="flex flex-wrap gap-3 pt-3 border-t border-[var(--color-border-subtle)]">
                    <form method="POST" action="{{ route('admin.display.toggle-pause') }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary">
                            {{ ($livePayload['display_settings']['playlist_paused'] ?? false) ? 'Lanjutkan Daftar Putar' : 'Jeda Daftar Putar' }}
                        </x-ui.button>
                    </form>

                    <form method="POST" action="{{ route('admin.display.skip-slide') }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary">Lewati Slide Saat Ini</x-ui.button>
                    </form>

                    <x-ui.button variant="subtle" :href="route('admin.display.playlist.index')">Atur Daftar Putar</x-ui.button>
                </div>
            @endif
        </x-admin.form-section>

        {{-- Critical Emergency Override Workflow (PRD Section 11.2) --}}
        <x-admin.form-section title="Pesan Darurat Keselamatan (Interupsi Kritis)" description="Gunakan hanya untuk kondisi keselamatan darurat (kebakaran, gempa, evakuasi, darurat medis).">
            @foreach ($activeOverrides as $override)
                <x-ui.alert tone="danger" :title="'AKTIF: '.$override->title">
                    <p>{{ $override->body }}</p>
                    <p class="text-xs mt-1">Berakhir: {{ $override->ends_at->setTimezone($currentMosque->timezone)->format('d M Y H:i') }}</p>
                    @if (auth()->user()->hasPermission('display.emergency', $currentMosque->id))
                        <form method="POST" action="{{ route('admin.emergency-overrides.destroy', $override) }}" class="mt-3">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" size="sm" variant="secondary">Akhiri Interupsi Darurat</x-ui.button>
                        </form>
                    @endif
                </x-ui.alert>
            @endforeach

            @if (auth()->user()->hasPermission('display.emergency', $currentMosque->id))
                <div x-data="confirmModal(false)">
                    <x-ui.button variant="danger" icon="alert" @click="show($event)">
                        Aktifkan Pesan Darurat Kritis
                    </x-ui.button>

                    <x-ui.modal name="emergency_override" title="Konfirmasi Pesan Darurat Kritis">
                        <x-ui.alert tone="danger" title="Peringatan Interupsi Layar">
                            {{ __('masjid.messages.critical_confirm') }}
                        </x-ui.alert>

                        <form id="emergencyForm" method="POST" action="{{ route('admin.emergency-overrides.store') }}" class="space-y-4">
                            @csrf
                            <x-ui.select
                                name="category"
                                label="Kategori Darurat"
                                required
                                :options="['safety' => 'Keselamatan / Evakuasi', 'medical' => 'Darurat Medis / Ambulans', 'disaster' => 'Bencana / Gempa', 'security' => 'Keamanan Mendesak']"
                            />
                            <x-ui.input name="title" label="Judul Pesan Darurat" required />
                            <x-ui.textarea name="body" label="Isi Instruksi Keselamatan" rows="3" required />
                            <x-ui.input name="duration_minutes" label="Durasi Aktif (Menit, maks 60)" type="number" min="1" max="60" value="10" required />
                            <x-ui.input name="reason" label="Alasan Aktivasi (Tercatat di Audit)" required />

                            <label class="flex items-start gap-3 p-3 rounded-[var(--radius-md)] bg-[var(--color-danger-bg)] border border-[var(--color-danger-fg)]/30 cursor-pointer">
                                <input type="checkbox" name="confirm_critical" value="1" required class="w-5 h-5 mt-0.5 accent-[var(--color-danger-fg)]">
                                <span class="text-sm font-bold text-[var(--color-danger-fg)]">
                                    Saya mengonfirmasi ini adalah kondisi keselamatan mendesak dan menyetujui interupsi penuh layar TV.
                                </span>
                            </label>
                        </form>

                        <x-slot:footer>
                            <x-ui.button variant="secondary" @click="close()">{{ __('masjid.actions.cancel') }}</x-ui.button>
                            <x-ui.button type="submit" form="emergencyForm" variant="danger">Aktifkan Interupsi Sekarang</x-ui.button>
                        </x-slot:footer>
                    </x-ui.modal>
                </div>
            @else
                <p class="text-sm text-[var(--color-ink-muted)]">Hanya Super Admin atau petugas berwenang darurat yang dapat mengaktifkan interupsi kritis.</p>
            @endif
        </x-admin.form-section>
    </div>
@endsection

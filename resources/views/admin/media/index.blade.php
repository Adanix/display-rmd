@extends('layouts.admin')

@section('title', __('masjid.nav.media'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.media')"
        description="Slide #6 di Layar TV — unggah poster potret rasio 3:4 (disarankan 1200×1600 atau 900×1200 px) atau video singkat. Setiap poster dapat dipasang atau disembunyikan kapan saja."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="list" :href="route('admin.display.playlist.index')">Atur Urutan Slide</x-ui.button>
            <x-ui.button variant="secondary" icon="eye" :href="route('admin.display.preview')">{{ __('masjid.actions.preview_tv') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    @php
        $allKindOptions = [
            'image' => 'Poster 3:4 / Foto (JPEG/PNG/WebP)',
            'video' => 'Video Singkat (MP4)',
            'logo' => 'Logo Masjid (PNG/WebP)',
            'receipt' => 'Bukti Kwitansi Keuangan (Privat)',
        ];
        $allowedKindSet = $allowedKinds ?? array_keys($allKindOptions);
        $kindOptions = array_intersect_key($allKindOptions, array_flip($allowedKindSet));
        $canApproveMedia = auth()->user()->hasPermission('media.approve', $currentMosque->id);
    @endphp

    <x-admin.form-section title="Unggah Poster 3:4 / Media Baru" description="Gunakan gambar potret rasio 3:4 (mis. 1200×1600 px) dan centang 'Tampilkan pada Slide Poster 3:4 TV' agar langsung masuk daftar putar panel tengah TV.">
        <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @csrf
            <x-ui.input name="title" label="Judul Poster / Media" required />
            <x-ui.select name="kind" label="Jenis Media" :options="$kindOptions" required />
            <x-ui.select name="crop_mode" label="Mode Tampilan Rasio 3:4 di TV" :options="['contain' => 'Utuh 3:4 (tanpa memotong teks poster — disarankan)', 'cover' => 'Penuh 3:4 (mengisi penuh bingkai 3:4)', 'original' => 'Rasio Asli']" required />

            <div class="flex flex-col gap-1.5">
                <label for="media_file" class="text-[15px] font-bold">Pilih Berkas <span class="text-[var(--color-danger-fg)]">*</span></label>
                <input id="media_file" type="file" name="file" required class="min-h-12 px-3 py-2.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
            </div>

            @if ($canApproveMedia && array_intersect(['image', 'video'], $allowedKindSet) !== [])
                <label class="md:col-span-2 flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="show_in_gallery" value="1" checked class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Tampilkan pada Slide Poster 3:4 di Layar TV (khusus Poster/Foto &amp; Video)</span>
                </label>
            @endif

            <div class="md:col-span-2 flex justify-end">
                <x-ui.button type="submit" icon="plus">Unggah &amp; Proses Media</x-ui.button>
            </div>
        </form>
    </x-admin.form-section>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse ($assets as $asset)
            @php
                $isPosterCapable = in_array($asset->kind, ['image', 'video'], true);
                $ratio = ($asset->width && $asset->height) ? round($asset->width / max(1, $asset->height), 2) : null;
                $is3x4 = $ratio !== null && abs($ratio - 0.75) <= 0.08;
            @endphp
            <article x-data="{ editing: false }" class="admin-card flex flex-col justify-between gap-4">
                <div class="space-y-2.5">
                    @if (in_array($asset->kind, ['image', 'logo'], true))
                        <div class="relative mx-auto w-full max-w-[14rem] aspect-[3/4] rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] overflow-hidden flex items-center justify-center">
                            <img src="{{ route('tv.media.show', ['media' => $asset->id, 'variant' => 'thumb']) }}" alt="{{ $asset->title }}" class="h-full w-full {{ $asset->crop_mode === 'cover' ? 'object-cover' : 'object-contain' }}">
                            @if ($isPosterCapable && $is3x4)
                                <span class="absolute top-2 right-2 px-2 py-0.5 rounded bg-black/75 text-white text-xs font-bold">3:4</span>
                            @endif
                        </div>
                    @endif
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-base font-bold leading-snug">{{ $asset->title }}</h3>
                        <x-ui.badge :status="$asset->status" />
                    </div>
                    <p class="text-sm text-[var(--color-ink-muted)]">
                        {{ \Illuminate\Support\Facades\Lang::has('masjid.media_kinds.'.$asset->kind) ? __('masjid.media_kinds.'.$asset->kind) : strtoupper($asset->kind) }} · {{ number_format($asset->size_bytes / 1024, 0) }} KB
                        @if ($asset->width) · {{ $asset->width }}×{{ $asset->height }} @endif
                        · Dipakai: {{ $asset->usages_count }}
                    </p>
                    @if ($isPosterCapable)
                        <div>
                            <x-ui.badge :status="$asset->show_in_gallery ? 'visible' : 'hidden'" :label="$asset->show_in_gallery ? 'Dipasang di Slide Poster TV' : 'Disembunyikan dari Slide TV'" />
                        </div>
                    @endif
                </div>

                {{-- Inline Edit Form --}}
                <form
                    x-show="editing"
                    x-cloak
                    method="POST"
                    action="{{ route('admin.media.update', $asset) }}"
                    class="space-y-3 pt-3 border-t border-[var(--color-border-subtle)] bg-[var(--color-surface-subtle)]/50 p-3 rounded-[var(--radius-md)]"
                >
                    @csrf
                    @method('PUT')
                    <x-ui.input name="title" label="Judul Media" :value="$asset->title" required />
                    <x-ui.select name="crop_mode" label="Mode Rasio 3:4" :value="$asset->crop_mode" :options="['contain' => 'Utuh (tanpa terpotong)', 'cover' => 'Penuh (cover 3:4)', 'original' => 'Asli']" required />
                    @if ($isPosterCapable && $canApproveMedia)
                        <label class="flex items-center gap-2.5 min-h-10 cursor-pointer">
                            <input type="checkbox" name="show_in_gallery" value="1" @checked($asset->show_in_gallery) class="w-4 h-4 accent-[var(--color-brand-primary)]">
                            <span class="text-sm font-bold">Pasang di Slide Poster 3:4 TV</span>
                        </label>
                    @endif
                    <div class="flex justify-end gap-2">
                        <x-ui.button type="button" size="sm" variant="secondary" @click="editing = false">Batal</x-ui.button>
                        <x-ui.button type="submit" size="sm">Simpan</x-ui.button>
                    </div>
                </form>

                <div class="flex flex-wrap gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                    @if ($asset->status !== 'approved' && $canApproveMedia)
                        <form method="POST" action="{{ route('admin.media.approve', $asset) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm">Setujui</x-ui.button>
                        </form>
                    @endif
                    @if ($isPosterCapable && $canApproveMedia)
                        <form method="POST" action="{{ route('admin.media.toggle-gallery', $asset) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm" :variant="$asset->show_in_gallery ? 'secondary' : 'primary'">
                                {{ $asset->show_in_gallery ? 'Sembunyikan' : 'Pasang di TV' }}
                            </x-ui.button>
                        </form>
                    @endif
                    <x-ui.button type="button" size="sm" variant="subtle" @click="editing = !editing">
                        <span x-text="editing ? 'Tutup' : 'Ubah'">Ubah</span>
                    </x-ui.button>
                    <form
                        method="POST"
                        action="{{ route('admin.media.destroy', $asset) }}"
                        data-confirm-title="Hapus Media?"
                        data-confirm-message="Hapus media {{ $asset->title }}? Berkas yang dihapus tidak dapat dikembalikan."
                        data-confirm-button="Ya, Hapus"
                        data-confirm-tone="danger"
                    >
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" size="sm" variant="danger" :disabled="$asset->usages_count > 0">Hapus</x-ui.button>
                    </form>
                </div>
            </article>
        @empty
            <div class="sm:col-span-2 lg:col-span-3">
                <x-ui.empty-state title="Pustaka poster & media masih kosong" description="Unggah poster potret rasio 3:4, logo masjid, atau bukti kwitansi melalui formulir di atas." />
            </div>
        @endforelse
    </div>

    <div>{{ $assets->links() }}</div>
@endsection

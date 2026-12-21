@extends('layouts.admin')

@section('title', __('masjid.nav.media'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.media')"
        description="Unggah poster (JPEG/PNG/WebP maks 10 MB), logo (PNG/WebP/SVG aman), video MP4 H.264 (maks 100 MB, 60 detik), atau bukti kwitansi privat."
    />

    <x-admin.form-section title="Unggah Media Baru" description="Metadata EXIF dihapus otomatis pada turunan layar TV. Berkas asli disimpan privat.">
        <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @csrf
            <x-ui.input name="title" label="Judul Media" required />
            <x-ui.select name="kind" label="Jenis Media" :options="['image' => 'Poster / Foto (JPEG/PNG/WebP)', 'logo' => 'Logo Masjid (PNG/WebP/SVG)', 'video' => 'Video Singkat (MP4)', 'receipt' => 'Bukti Kwitansi Keuangan (Privat)']" required />
            <x-ui.select name="crop_mode" label="Mode Pemotongan TV" :options="['contain' => 'Utuh (tanpa memotong teks poster)', 'cover' => 'Penuh (mengisi bingkai foto galeri)', 'original' => 'Rasio Asli']" required />

            <div class="flex flex-col gap-1.5">
                <label for="media_file" class="text-[15px] font-bold">Pilih Berkas <span class="text-[var(--color-danger-fg)]">*</span></label>
                <input id="media_file" type="file" name="file" required class="min-h-12 px-3 py-2.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
            </div>

            <label class="md:col-span-2 flex items-center gap-3 min-h-11 cursor-pointer">
                <input type="checkbox" name="show_in_gallery" value="1" class="w-5 h-5 accent-[var(--color-brand-primary)]">
                <span class="font-bold text-[15px]">Tampilkan di Galeri Foto/Video Layar TV (tidak berlaku untuk kwitansi privat)</span>
            </label>

            <div class="md:col-span-2 flex justify-end">
                <x-ui.button type="submit" icon="plus">Unggah & Proses Media</x-ui.button>
            </div>
        </form>
    </x-admin.form-section>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse ($assets as $asset)
            <article class="admin-card flex flex-col justify-between gap-4">
                <div class="space-y-2">
                    @if (in_array($asset->kind, ['image', 'logo'], true))
                        <div class="aspect-video rounded-[var(--radius-md)] bg-[var(--color-canvas)] border border-[var(--color-border-subtle)] overflow-hidden flex items-center justify-center">
                            <img src="{{ route('tv.media.show', ['media' => $asset->id, 'variant' => 'thumb']) }}" alt="{{ $asset->title }}" class="max-h-full max-w-full object-contain">
                        </div>
                    @endif
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-base font-bold">{{ $asset->title }}</h3>
                        <x-ui.badge :status="$asset->status" />
                    </div>
                    <p class="text-sm text-[var(--color-ink-muted)]">
                        {{ \Illuminate\Support\Facades\Lang::has('masjid.media_kinds.'.$asset->kind) ? __('masjid.media_kinds.'.$asset->kind) : strtoupper($asset->kind) }} · {{ number_format($asset->size_bytes / 1024, 0) }} KB
                        @if ($asset->width) · {{ $asset->width }}×{{ $asset->height }} @endif
                        · Dipakai: {{ $asset->usages_count }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                    @if ($asset->status !== 'approved' && auth()->user()->hasPermission('media.approve', $currentMosque->id))
                        <form method="POST" action="{{ route('admin.media.approve', $asset) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm">Setujui</x-ui.button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.media.destroy', $asset) }}" onsubmit="return confirm('Hapus media ini?')">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" size="sm" variant="danger" :disabled="$asset->usages_count > 0">Hapus</x-ui.button>
                    </form>
                </div>
            </article>
        @empty
            <div class="sm:col-span-2 lg:col-span-3">
                <x-ui.empty-state title="Pustaka media masih kosong" description="Unggah poster kajian, logo masjid, atau gambar QRIS resmi melalui formulir di atas." />
            </div>
        @endforelse
    </div>

    <div>{{ $assets->links() }}</div>
@endsection

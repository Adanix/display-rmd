@extends('layouts.admin')

@section('title', $education->exists ? 'Ubah Materi Edukasi' : 'Tambah Materi Edukasi Islam')

@section('content')
    <x-admin.page-header
        :title="$education->exists ? 'Ubah Materi Edukasi' : 'Tambah Materi Edukasi Islam'"
        description="Teks Arab ditampilkan menggunakan Noto Naskh Arabic (RTL). Sumber dan rujukan wajib diisi dan ditinjau sebelum publikasi."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.education.index')">{{ __('masjid.actions.back') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ $education->exists ? route('admin.education.update', $education) : route('admin.education.store') }}" class="space-y-6">
        @csrf
        @if ($education->exists)
            @method('PUT')
        @endif

        <x-admin.form-section title="Konten & Rujukan Resmi">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input name="title" label="Judul Materi" :value="$contentItem->title" required />
                <x-ui.select name="education_type" label="Jenis Materi" :value="$education->education_type?->value ?? 'quran_verse'" :options="['quran_verse' => 'Ayat Al-Qur\'an', 'hadith' => 'Hadits', 'mosque_etiquette' => 'Adab Masjid']" required />
                <x-ui.input name="source_name" label="Sumber / Kitab / Edisi Terjemahan" :value="$education->source_name" required help="Contoh: Al-Qur'an Terjemahan Kemenag RI, Shahih Bukhari." />
                <x-ui.input name="reference" label="Surah & Ayat / Nomor Hadits" :value="$education->reference" required help="Contoh: QS. Al-Baqarah: 43 atau HR. Bukhari No. 528." />
                <x-ui.input name="grade" label="Derajat Hadits (Wajib untuk Hadits)" :value="$education->grade" help="Contoh: Shahih / Hasan." />
            </div>

            <x-ui.textarea name="arabic_text" label="Teks Arab (RTL)" rows="3" dir="rtl" lang="ar" class="font-arabic text-2xl" :value="$education->arabic_text" />
            <x-ui.textarea name="translation" label="Terjemahan / Pesan Adab" rows="4" :value="$education->translation" required />
            <x-ui.textarea name="context_note" label="Catatan Konteks Singkat (Opsional)" rows="2" :value="$education->context_note" />

            <div class="flex justify-end pt-3 border-t border-[var(--color-border-subtle)]">
                <x-ui.button type="submit">Simpan sebagai Draf untuk Ditinjau</x-ui.button>
            </div>
        </x-admin.form-section>
    </form>
@endsection

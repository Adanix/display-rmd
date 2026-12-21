@extends('layouts.auth')

@section('title', 'Pemulihan Kata Sandi')

@section('content')
    <div class="space-y-1">
        <h1>Pemulihan Kata Sandi</h1>
        <p class="text-base text-[var(--color-ink-secondary)]">Masukkan email terdaftar untuk menerima tautan pengaturan ulang kata sandi.</p>
    </div>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <x-ui.input name="email" label="Alamat Email" type="email" required autocomplete="email" />

        <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
            <a href="{{ route('login') }}" class="text-[15px] font-bold text-[var(--color-ink-secondary)] underline">Kembali ke halaman masuk</a>
            <x-ui.button type="submit">Kirim Tautan Pemulihan</x-ui.button>
        </div>
    </form>
@endsection

@extends('layouts.auth')

@section('title', 'Atur Ulang Kata Sandi')

@section('content')
    <div class="space-y-1">
        <h1>Atur Ulang Kata Sandi</h1>
        <p class="text-base text-[var(--color-ink-secondary)]">Gunakan minimal 12 karakter untuk keamanan akun pengurus.</p>
    </div>

    <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-ui.input name="email" label="Alamat Email" type="email" :value="$email" required autocomplete="email" />
        <x-ui.input name="password" label="Kata Sandi Baru" type="password" required autocomplete="new-password" help="Minimal 12 karakter." />
        <x-ui.input name="password_confirmation" label="Konfirmasi Kata Sandi Baru" type="password" required autocomplete="new-password" />

        <x-ui.button type="submit" class="w-full" size="lg">Simpan Kata Sandi Baru</x-ui.button>
    </form>
@endsection

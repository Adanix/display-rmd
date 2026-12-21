@extends('layouts.auth')

@section('title', 'Masuk Pengurus — '.__('masjid.short_brand'))

@section('content')
    <div class="space-y-1">
        <h1>Masuk ke Dasbor Masjid</h1>
        <p class="text-base text-[var(--color-ink-secondary)]">Gunakan akun resmi pengurus atau bendahara masjid.</p>
    </div>

    <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
        @csrf

        <x-ui.input
            name="email"
            label="Alamat Email"
            type="email"
            required
            autocomplete="email"
        />

        <x-ui.input
            name="password"
            label="Kata Sandi"
            type="password"
            required
            autocomplete="current-password"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <label class="inline-flex items-center gap-2.5 min-h-11 text-[15px] cursor-pointer">
                <input type="checkbox" name="remember" value="1" class="w-5 h-5 accent-[var(--color-brand-primary)]">
                <span>Ingat perangkat ini</span>
            </label>

            <a href="{{ route('password.request') }}" class="text-[15px] font-bold text-[var(--color-brand-primary)] underline underline-offset-4">
                Lupa kata sandi?
            </a>
        </div>

        <x-ui.button type="submit" class="w-full" size="lg">
            {{ __('masjid.actions.sign_in') }}
        </x-ui.button>
    </form>

    <div class="pt-4 border-t border-[var(--color-border-subtle)] flex items-center justify-between text-sm text-[var(--color-ink-muted)]">
        <span>Memasang perangkat layar TV?</span>
        <a href="{{ route('tv.pair') }}" class="font-bold text-[var(--color-brand-primary)] underline">Halaman Pemasangan TV</a>
    </div>
@endsection

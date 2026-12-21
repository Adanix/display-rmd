@extends('layouts.tv')

@section('title', 'Layar Informasi Masjid Belum Dikonfigurasi')

@section('content')
    <div class="min-h-screen flex items-center justify-center bg-[var(--color-canvas)] text-[var(--color-ink-primary)] p-8">
        <div class="max-w-xl w-full bg-[var(--color-surface)] border border-[var(--color-border-subtle)] rounded-3xl p-10 text-center space-y-5 shadow-sm">
            <div class="w-16 h-16 mx-auto rounded-2xl bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] flex items-center justify-center text-2xl font-bold">
                M
            </div>
            <h1 class="text-3xl font-bold text-[var(--color-ink-primary)]">Layar Display Masjid</h1>
            <p class="text-lg text-[var(--color-ink-secondary)] leading-relaxed">
                Belum ada profil masjid aktif yang dikonfigurasi. Silakan masuk ke panel pengelola untuk melengkapi data masjid dan mempublikasikan tampilan pertama.
            </p>
            <div class="pt-2">
                <a
                    href="{{ route('login') }}"
                    class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] hover:bg-[var(--color-brand-hover)] font-bold text-base transition-colors"
                >
                    Masuk ke Panel Pengelola
                </a>
            </div>
        </div>
    </div>
@endsection

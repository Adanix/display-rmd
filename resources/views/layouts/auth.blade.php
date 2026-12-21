<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('masjid.app_name'))</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[var(--color-canvas)] text-[var(--color-ink-primary)] min-h-svh flex flex-col">
    <header class="w-full max-w-2xl mx-auto px-4 pt-6 flex items-center justify-between gap-4">
        <a href="{{ route('login') }}" class="flex items-center gap-3">
            <span class="w-11 h-11 rounded-[var(--radius-md)] bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] flex items-center justify-center shrink-0">
                <x-ui.icon name="building" class="w-6 h-6" />
            </span>
            <span class="font-bold text-lg text-[var(--color-ink-primary)]">{{ __('masjid.short_brand') }}</span>
        </a>

        <form method="POST" action="{{ route('locale.update') }}" class="flex items-center gap-2">
            @csrf
            <input type="hidden" name="locale" value="{{ app()->getLocale() === 'id' ? 'en' : 'id' }}">
            <button type="submit" class="min-h-11 px-3.5 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)]">
                {{ app()->getLocale() === 'id' ? 'English' : 'Bahasa Indonesia' }}
            </button>
        </form>
    </header>

    <main class="flex-1 flex items-center justify-center px-4 py-8">
        <div class="w-full max-w-lg admin-card space-y-6">
            @if (session('status'))
                <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
            @endif

            @if ($errors->any())
                <x-ui.alert tone="danger" title="Periksa kembali isian formulir">
                    <ul class="list-disc pl-5 space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif

            @yield('content')
        </div>
    </main>
</body>
</html>

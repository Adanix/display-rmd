<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (session('mdis_display_published_version'))
        <meta name="mdis-published-version" content="{{ session('mdis_display_published_version') }}">
    @endif
    <title>@yield('title', __('masjid.nav.overview')) — {{ $currentMosque->name ?? __('masjid.short_brand') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/svg/logo-masjid.svg') }}">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    x-data="{ drawerOpen: false }"
    class="bg-[var(--color-canvas)] text-[var(--color-ink-primary)] min-h-svh"
>
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:px-4 focus:py-3 focus:bg-[var(--color-brand-primary)] focus:text-[var(--color-brand-on-primary)] focus:rounded-[var(--radius-md)]">
        Lompat ke konten utama
    </a>

    @php
        $user = auth()->user();
        $mosqueId = $currentMosque?->id;
        $navData = \App\Support\AdminNavigation::sidebarGroupsFor($user, $mosqueId);
        $visibleGroups = $navData['groups'];
        $initialOpenGroups = $navData['initial_open_keys'];
        $userRoleLabels = \App\Support\AdminNavigation::roleLabelsFor($user, $mosqueId);
        $isDashboardActive = request()->routeIs('admin.dashboard');
    @endphp

    <div class="min-h-svh flex">
        {{-- Desktop Sidebar --}}
        <aside
            x-data="sidebarNav(@js($initialOpenGroups))"
            class="hidden lg:flex lg:flex-col admin-sidebar-width shrink-0 bg-[var(--color-surface)] border-r border-[var(--color-border-subtle)] sticky top-0 h-dvh overflow-hidden"
        >
            <div class="p-4 border-b border-[var(--color-border-subtle)] flex items-center gap-3 shrink-0">
                <x-mosque-logo class="w-10 h-10 shrink-0 text-[var(--color-brand-primary)]" />
                <div class="min-w-0">
                    <p class="font-bold text-[15px] leading-tight text-[var(--color-ink-primary)] truncate">{{ $currentMosque->name ?? __('masjid.short_brand') }}</p>
                    <p class="text-xs text-[var(--color-ink-muted)] truncate">{{ __('masjid.short_brand') }}</p>
                </div>
            </div>

            {{-- Quick Menu Search --}}
            <div class="px-3 pt-3 pb-2 shrink-0">
                <div class="relative">
                    <x-ui.icon name="search" class="w-4 h-4 text-[var(--color-ink-muted)] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        type="search"
                        x-model="search"
                        placeholder="Cari menu..."
                        aria-label="Cari menu navigasi"
                        class="w-full min-h-10 pl-9 pr-3 text-sm rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-canvas)] text-[var(--color-ink-primary)] placeholder:text-[var(--color-ink-muted)] focus:bg-[var(--color-surface)] focus:border-[var(--color-brand-primary)]"
                    >
                </div>
            </div>

            <nav aria-label="Menu utama" class="px-3 pb-4 space-y-2 flex-1 overflow-y-auto">
                {{-- Home / Overview --}}
                <a
                    href="{{ route('admin.dashboard') }}"
                    x-show="matchesItem('{{ __('masjid.nav.overview') }} dashboard beranda')"
                    @if ($isDashboardActive) aria-current="page" @endif
                    @class([
                        'min-h-11 px-3 py-2 rounded-[var(--radius-md)] flex items-center gap-2.5 text-[15px] font-bold transition-colors',
                        'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]' => $isDashboardActive,
                        'text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]' => ! $isDashboardActive,
                    ])
                >
                    <x-ui.icon name="home" class="w-5 h-5 shrink-0" />
                    <span class="truncate">{{ __('masjid.nav.overview') }}</span>
                </a>

                {{-- 5 Collapsible Accordion Groups --}}
                @foreach ($visibleGroups as $group)
                    <div
                        x-show="matchesGroup(@js($group['labels']))"
                        class="pt-1 border-t border-[var(--color-border-subtle)]/70"
                    >
                        <button
                            type="button"
                            @click="toggle('{{ $group['key'] }}')"
                            :aria-expanded="isOpen('{{ $group['key'] }}')"
                            class="w-full min-h-10 px-2.5 py-1.5 rounded-[var(--radius-sm)] flex items-center justify-between gap-2 text-xs font-bold uppercase tracking-wider text-[var(--color-ink-muted)] hover:text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]/60 cursor-pointer transition-colors"
                        >
                            <span class="truncate">{{ $group['label'] }}</span>
                            <x-ui.icon
                                name="chevron-down"
                                class="w-4 h-4 shrink-0 transition-transform duration-150"
                                x-bind:class="isOpen('{{ $group['key'] }}') ? 'rotate-180' : ''"
                            />
                        </button>

                        <div x-show="isOpen('{{ $group['key'] }}')" x-cloak class="mt-1 space-y-0.5">
                            @foreach ($group['items'] as $item)
                                @php $isActive = request()->routeIs($item['active']); @endphp
                                <a
                                    href="{{ route($item['route']) }}"
                                    x-show="matchesItem(@js($item['label']))"
                                    @if ($isActive) aria-current="page" @endif
                                    @class([
                                        'min-h-10 px-3 py-1.5 rounded-[var(--radius-md)] flex items-center gap-2.5 text-[14px] font-bold transition-colors',
                                        'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]' => $isActive,
                                        'text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]' => ! $isActive,
                                    ])
                                >
                                    <x-ui.icon :name="$item['icon']" class="w-4 h-4 shrink-0" />
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            @if ($user)
                <div class="p-3 border-t border-[var(--color-border-subtle)] bg-[var(--color-canvas)]/70 shrink-0 space-y-1.5">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-[var(--color-ink-primary)] truncate">{{ $user->name }}</p>
                        <p class="text-xs text-[var(--color-ink-muted)] truncate">{{ $user->email }}</p>
                    </div>
                    @if ($userRoleLabels !== [])
                        <div class="flex flex-wrap gap-1">
                            @foreach ($userRoleLabels as $roleLabel)
                                <x-ui.badge status="info" :label="$roleLabel" />
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </aside>

        {{-- Mobile / Tablet / Foldable Drawer --}}
        <div
            x-show="drawerOpen"
            x-cloak
            @keydown.escape.window="drawerOpen = false"
            class="fixed inset-0 z-50 lg:hidden flex"
            role="dialog"
            aria-modal="true"
            aria-label="Navigasi menu"
        >
            <div @click="drawerOpen = false" class="fixed inset-0 bg-black/50"></div>
            <div
                x-data="sidebarNav(@js($initialOpenGroups))"
                class="relative w-[min(86vw,20rem)] max-w-full bg-[var(--color-surface)] h-dvh overflow-hidden border-r border-[var(--color-border-strong)] flex flex-col"
            >
                <div class="p-4 border-b border-[var(--color-border-subtle)] flex items-center justify-between gap-2 shrink-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <x-mosque-logo class="w-8 h-8 shrink-0 text-[var(--color-brand-primary)]" />
                        <span class="font-bold text-base truncate">{{ $currentMosque->name ?? __('masjid.short_brand') }}</span>
                    </div>
                    <button type="button" @click="drawerOpen = false" class="min-w-11 min-h-11 inline-flex items-center justify-center rounded-[var(--radius-md)] hover:bg-[var(--color-surface-subtle)] cursor-pointer" aria-label="Tutup menu">
                        <x-ui.icon name="x" class="w-6 h-6" />
                    </button>
                </div>

                <div class="px-3 pt-3 pb-2 shrink-0">
                    <div class="relative">
                        <x-ui.icon name="search" class="w-4 h-4 text-[var(--color-ink-muted)] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            type="search"
                            x-model="search"
                            placeholder="Cari menu..."
                            aria-label="Cari menu navigasi"
                            class="w-full min-h-10 pl-9 pr-3 text-sm rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-canvas)]"
                        >
                    </div>
                </div>

                <nav class="px-3 pb-4 space-y-2 flex-1 overflow-y-auto">
                    <a
                        href="{{ route('admin.dashboard') }}"
                        x-show="matchesItem('{{ __('masjid.nav.overview') }} dashboard beranda')"
                        @class([
                            'min-h-11 px-3 py-2 rounded-[var(--radius-md)] flex items-center gap-3 text-[15px] font-bold',
                            'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]' => $isDashboardActive,
                            'text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]' => ! $isDashboardActive,
                        ])
                    >
                        <x-ui.icon name="home" class="w-5 h-5 shrink-0" />
                        <span>{{ __('masjid.nav.overview') }}</span>
                    </a>

                    @foreach ($visibleGroups as $group)
                        <div
                            x-show="matchesGroup(@js($group['labels']))"
                            class="pt-1 border-t border-[var(--color-border-subtle)]/70"
                        >
                            <button
                                type="button"
                                @click="toggle('{{ $group['key'] }}')"
                                :aria-expanded="isOpen('{{ $group['key'] }}')"
                                class="w-full min-h-10 px-2.5 py-1.5 rounded-[var(--radius-sm)] flex items-center justify-between gap-2 text-xs font-bold uppercase tracking-wider text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-subtle)]/60 cursor-pointer"
                            >
                                <span class="truncate">{{ $group['label'] }}</span>
                                <x-ui.icon
                                    name="chevron-down"
                                    class="w-4 h-4 shrink-0 transition-transform duration-150"
                                    x-bind:class="isOpen('{{ $group['key'] }}') ? 'rotate-180' : ''"
                                />
                            </button>

                            <div x-show="isOpen('{{ $group['key'] }}')" x-cloak class="mt-1 space-y-0.5">
                                @foreach ($group['items'] as $item)
                                    @php $isActive = request()->routeIs($item['active']); @endphp
                                    <a
                                        href="{{ route($item['route']) }}"
                                        x-show="matchesItem(@js($item['label']))"
                                        @class([
                                            'min-h-11 px-3 py-2 rounded-[var(--radius-md)] flex items-center gap-3 text-[15px] font-bold',
                                            'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]' => $isActive,
                                            'text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]' => ! $isActive,
                                        ])
                                    >
                                        <x-ui.icon :name="$item['icon']" class="w-5 h-5 shrink-0" />
                                        <span>{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </nav>

                @if ($user)
                    <div class="p-3 border-t border-[var(--color-border-subtle)] bg-[var(--color-canvas)]/70 shrink-0 space-y-1.5">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-[var(--color-ink-primary)] truncate">{{ $user->name }}</p>
                            <p class="text-xs text-[var(--color-ink-muted)] truncate">{{ $user->email }}</p>
                        </div>
                        @if ($userRoleLabels !== [])
                            <div class="flex flex-wrap gap-1">
                                @foreach ($userRoleLabels as $roleLabel)
                                    <x-ui.badge status="info" :label="$roleLabel" />
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- Main Shell --}}
        <div class="flex-1 min-w-0 flex flex-col">
            <header class="sticky top-0 z-30 bg-[var(--color-surface)] border-b border-[var(--color-border-subtle)] admin-gutter py-3 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <button
                        type="button"
                        @click="drawerOpen = true"
                        class="lg:hidden min-w-11 min-h-11 inline-flex items-center justify-center rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)] shrink-0 cursor-pointer"
                        aria-label="Buka menu navigasi"
                    >
                        <x-ui.icon name="menu" class="w-6 h-6" />
                    </button>

                    <div class="min-w-0">
                        <p class="text-sm font-bold text-[var(--color-ink-muted)] truncate">@yield('breadcrumb', $currentMosque->name ?? '')</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('home') }}" target="_blank" rel="noopener noreferrer" class="hidden sm:inline-flex min-h-10 px-3 items-center gap-1.5 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)]">
                        <x-ui.icon name="tv" class="w-4 h-4" />
                        <span>Lihat Layar TV</span>
                    </a>

                    <form method="POST" action="{{ route('locale.update') }}">
                        @csrf
                        <input type="hidden" name="locale" value="{{ app()->getLocale() === 'id' ? 'en' : 'id' }}">
                        <button type="submit" class="min-h-10 px-3 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)] cursor-pointer">
                            {{ app()->getLocale() === 'id' ? 'EN' : 'ID' }}
                        </button>
                    </form>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="min-h-10 px-3.5 inline-flex items-center gap-2 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] hover:bg-[var(--color-danger-bg)] hover:text-[var(--color-danger-fg)] cursor-pointer">
                            <x-ui.icon name="logout" class="w-4 h-4" />
                            <span class="hidden sm:inline">{{ __('masjid.actions.sign_out') }}</span>
                        </button>
                    </form>
                </div>
            </header>

            {{-- Session Idle Guard (active only when MASJID_SESSION_IDLE_MINUTES > 0) --}}
            @php $idleTimeoutMinutes = (int) config('masjid.security.idle_timeout_minutes', 0); @endphp
            @if ($idleTimeoutMinutes > 0)
                <div
                    x-data="idleGuard({{ $idleTimeoutMinutes }}, '{{ route('admin.dashboard') }}')"
                    x-show="warningVisible"
                    x-cloak
                    class="admin-gutter pt-4"
                >
                    <x-ui.alert tone="warning" :title="__('masjid.messages.session_expiring')">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span>Sisa waktu sekitar <strong x-text="remainingSeconds"></strong> detik.</span>
                            <x-ui.button size="sm" @click="extendSession()">{{ __('masjid.messages.extend_session') }}</x-ui.button>
                        </div>
                    </x-ui.alert>
                </div>
            @endif

            <main id="main-content" class="flex-1 admin-gutter py-6 w-full max-w-[90rem] mx-auto space-y-6">
                @if (session('status'))
                    <x-ui.alert tone="success" dismissible>{{ session('status') }}</x-ui.alert>
                @endif

                @if (session('warning'))
                    <x-ui.alert tone="warning" dismissible>{{ session('warning') }}</x-ui.alert>
                @endif

                @if (session('error'))
                    <x-ui.alert tone="danger" dismissible>{{ session('error') }}</x-ui.alert>
                @endif

                @if ($errors->any())
                    <x-ui.alert tone="danger" title="Terdapat kesalahan pada isian formulir">
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-ui.alert>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    <x-ui.confirm-dialog />
    <x-ui.toast-container />
</body>
</html>

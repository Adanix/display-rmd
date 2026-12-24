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
        $can = fn (string $perm): bool => $user !== null && $user->hasPermission($perm, $mosqueId);

        $navGroups = [
            [
                'label' => null,
                'items' => [
                    ['route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'label' => __('masjid.nav.overview'), 'icon' => 'home', 'show' => true],
                ],
            ],
            [
                'label' => __('masjid.nav.group_tv'),
                'items' => [
                    ['route' => 'admin.display.index', 'active' => 'admin.display.index', 'label' => __('masjid.nav.display_overview'), 'icon' => 'tv', 'show' => $can('display.view')],
                    ['route' => 'admin.display.preview', 'active' => 'admin.display.preview', 'label' => __('masjid.nav.display_preview'), 'icon' => 'eye', 'show' => $can('display.view')],
                    ['route' => 'admin.display.playlist.index', 'active' => 'admin.display.playlist.*', 'label' => __('masjid.nav.playlist'), 'icon' => 'list', 'show' => $can('display.manage')],
                    ['route' => 'admin.display.settings.edit', 'active' => 'admin.display.settings.*', 'label' => __('masjid.nav.display_settings'), 'icon' => 'sliders', 'show' => $can('display.manage')],
                    ['route' => 'admin.devices.index', 'active' => 'admin.devices.*', 'label' => __('masjid.nav.devices'), 'icon' => 'tv', 'show' => $can('device.view') || $can('device.manage')],
                ],
            ],
            [
                'label' => __('masjid.nav.group_worship'),
                'items' => [
                    ['route' => 'admin.prayer.schedule.index', 'active' => 'admin.prayer.schedule.*', 'label' => __('masjid.nav.prayer_schedule'), 'icon' => 'clock', 'show' => $can('prayer.view')],
                    ['route' => 'admin.prayer.settings.edit', 'active' => 'admin.prayer.settings.*', 'label' => __('masjid.nav.prayer_settings'), 'icon' => 'sliders', 'show' => $can('prayer.manage')],
                    ['route' => 'admin.friday-schedules.index', 'active' => 'admin.friday-schedules.*', 'label' => __('masjid.nav.friday_schedules'), 'icon' => 'calendar', 'show' => $can('content.view') || $can('content.manage')],
                    ['route' => 'admin.kultum-schedules.index', 'active' => 'admin.kultum-schedules.*', 'label' => __('masjid.nav.kultum_schedules'), 'icon' => 'book', 'show' => $can('content.view') || $can('content.manage')],
                    ['route' => 'admin.phbi-events.index', 'active' => 'admin.phbi-events.*', 'label' => __('masjid.nav.phbi_events'), 'icon' => 'moon', 'show' => $can('content.view') || $can('content.manage')],
                ],
            ],
            [
                'label' => __('masjid.nav.group_content'),
                'items' => [
                    ['route' => 'admin.events.index', 'active' => 'admin.events.*', 'label' => __('masjid.nav.events'), 'icon' => 'calendar', 'show' => $can('content.view') || $can('content.draft') || $can('content.manage')],
                    ['route' => 'admin.announcements.index', 'active' => 'admin.announcements.*', 'label' => __('masjid.nav.announcements'), 'icon' => 'megaphone', 'show' => $can('content.view') || $can('content.draft') || $can('content.manage')],
                    ['route' => 'admin.serambi-bookings.index', 'active' => 'admin.serambi-bookings.*', 'label' => __('masjid.nav.serambi_bookings'), 'icon' => 'building', 'show' => $can('content.view') || $can('content.manage')],
                    ['route' => 'admin.education.index', 'active' => 'admin.education.*', 'label' => __('masjid.nav.education'), 'icon' => 'book', 'show' => $can('education.manage') || $can('content.view')],
                    ['route' => 'admin.media.index', 'active' => 'admin.media.*', 'label' => __('masjid.nav.media'), 'icon' => 'image', 'show' => $can('media.manage')],
                ],
            ],
            [
                'label' => __('masjid.nav.group_finance'),
                'items' => [
                    ['route' => 'admin.finance.accounts.index', 'active' => 'admin.finance.accounts.*', 'label' => __('masjid.nav.fund_accounts'), 'icon' => 'wallet', 'show' => $can('finance.manage')],
                    ['route' => 'admin.finance.entries.index', 'active' => 'admin.finance.entries.*', 'label' => __('masjid.nav.finance_entries'), 'icon' => 'receipt', 'show' => $can('finance.manage')],
                    ['route' => 'admin.finance.reports.index', 'active' => 'admin.finance.reports.*', 'label' => __('masjid.nav.finance_reports'), 'icon' => 'receipt', 'show' => $can('finance.report') || $can('finance.view_aggregate')],
                    ['route' => 'admin.finance.donation-instructions.index', 'active' => 'admin.finance.donation-instructions.*', 'label' => __('masjid.nav.donation_instructions'), 'icon' => 'qr', 'show' => $can('donation.manage') || $can('donation.approve') || $can('finance.view_aggregate')],
                ],
            ],
            [
                'label' => __('masjid.nav.group_seasonal'),
                'items' => [
                    ['route' => 'admin.ramadan.index', 'active' => 'admin.ramadan.index', 'label' => __('masjid.nav.ramadan'), 'icon' => 'moon', 'show' => $can('program.view') || $can('program.manage')],
                    ['route' => 'admin.ramadan.finance', 'active' => 'admin.ramadan.finance', 'label' => __('masjid.nav.ramadan_finance'), 'icon' => 'wallet', 'show' => $can('finance.report') || $can('finance.view_aggregate')],
                    ['route' => 'admin.qurban.index', 'active' => 'admin.qurban.*', 'label' => __('masjid.nav.qurban'), 'icon' => 'heart', 'show' => $can('program.view') || $can('program.manage')],
                ],
            ],
            [
                'label' => __('masjid.nav.group_admin'),
                'items' => [
                    ['route' => 'admin.users.index', 'active' => 'admin.users.*', 'label' => __('masjid.nav.users'), 'icon' => 'users', 'show' => $can('user.manage')],
                    ['route' => 'admin.mosque-profile.edit', 'active' => 'admin.mosque-profile.*', 'label' => __('masjid.nav.mosque_profile'), 'icon' => 'building', 'show' => $can('mosque.manage') || $can('mosque.view')],
                    ['route' => 'admin.settings.edit', 'active' => 'admin.settings.*', 'label' => __('masjid.nav.system_settings'), 'icon' => 'settings', 'show' => $can('system.manage')],
                    ['route' => 'admin.audit-logs.index', 'active' => 'admin.audit-logs.*', 'label' => __('masjid.nav.audit_logs'), 'icon' => 'shield', 'show' => $can('audit.view')],
                    ['route' => 'admin.system.health', 'active' => 'admin.system.health', 'label' => __('masjid.nav.system_health'), 'icon' => 'activity', 'show' => $can('system.health')],
                ],
            ],
        ];
    @endphp

    <div class="min-h-svh flex">
        {{-- Desktop Sidebar (only when main retains >=42rem: lg = 64rem -> 64 - 18 = 46rem) --}}
        <aside class="hidden lg:flex lg:flex-col admin-sidebar-width shrink-0 bg-[var(--color-surface)] border-r border-[var(--color-border-subtle)] sticky top-0 h-dvh overflow-y-auto">
            <div class="p-4 border-b border-[var(--color-border-subtle)] flex items-center gap-3">
                <span class="w-11 h-11 rounded-[var(--radius-md)] bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)] flex items-center justify-center shrink-0">
                    <x-ui.icon name="building" class="w-6 h-6" />
                </span>
                <div class="min-w-0">
                    <p class="font-bold text-base leading-tight text-[var(--color-ink-primary)] truncate">{{ $currentMosque->name ?? __('masjid.short_brand') }}</p>
                    <p class="text-sm text-[var(--color-ink-muted)] truncate">{{ __('masjid.short_brand') }}</p>
                </div>
            </div>

            <nav aria-label="Menu utama" class="p-3 space-y-5 flex-1">
                @foreach ($navGroups as $group)
                    @php
                        $visibleItems = array_values(array_filter($group['items'], fn ($item): bool => $item['show']));
                    @endphp
                    @if ($visibleItems !== [])
                        <div class="space-y-1">
                            @if ($group['label'])
                                <p class="px-3 pt-1 pb-1 text-sm font-bold text-[var(--color-ink-muted)]">{{ $group['label'] }}</p>
                            @endif
                            @foreach ($visibleItems as $item)
                                @php $isActive = request()->routeIs($item['active']); @endphp
                                <a
                                    href="{{ route($item['route']) }}"
                                    @if ($isActive) aria-current="page" @endif
                                    @class([
                                        'min-h-12 px-3 py-2 rounded-[var(--radius-md)] flex items-center gap-3 text-[15px] font-bold transition-colors',
                                        'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]' => $isActive,
                                        'text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]' => ! $isActive,
                                    ])
                                >
                                    <x-ui.icon :name="$item['icon']" class="w-5 h-5 shrink-0" />
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </nav>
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
            <div class="relative w-[min(85vw,20rem)] max-w-full bg-[var(--color-surface)] h-dvh overflow-y-auto border-r border-[var(--color-border-strong)] flex flex-col">
                <div class="p-4 border-b border-[var(--color-border-subtle)] flex items-center justify-between gap-2">
                    <span class="font-bold text-base truncate">{{ $currentMosque->name ?? __('masjid.short_brand') }}</span>
                    <button type="button" @click="drawerOpen = false" class="min-w-12 min-h-12 inline-flex items-center justify-center rounded-[var(--radius-md)] hover:bg-[var(--color-surface-subtle)]" aria-label="Tutup menu">
                        <x-ui.icon name="x" class="w-6 h-6" />
                    </button>
                </div>

                <nav class="p-3 space-y-5 flex-1">
                    @foreach ($navGroups as $group)
                        @php
                            $visibleItems = array_values(array_filter($group['items'], fn ($item): bool => $item['show']));
                        @endphp
                        @if ($visibleItems !== [])
                            <div class="space-y-1">
                                @if ($group['label'])
                                    <p class="px-3 pt-1 pb-1 text-sm font-bold text-[var(--color-ink-muted)]">{{ $group['label'] }}</p>
                                @endif
                                @foreach ($visibleItems as $item)
                                    @php $isActive = request()->routeIs($item['active']); @endphp
                                    <a
                                        href="{{ route($item['route']) }}"
                                        @class([
                                            'min-h-12 px-3 py-2 rounded-[var(--radius-md)] flex items-center gap-3 text-[15px] font-bold',
                                            'bg-[var(--color-brand-primary)] text-[var(--color-brand-on-primary)]' => $isActive,
                                            'text-[var(--color-ink-primary)] hover:bg-[var(--color-surface-subtle)]' => ! $isActive,
                                        ])
                                    >
                                        <x-ui.icon :name="$item['icon']" class="w-5 h-5 shrink-0" />
                                        <span>{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </nav>
            </div>
        </div>

        {{-- Main Shell --}}
        <div class="flex-1 min-w-0 flex flex-col">
            <header class="sticky top-0 z-30 bg-[var(--color-surface)] border-b border-[var(--color-border-subtle)] admin-gutter py-3 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <button
                        type="button"
                        @click="drawerOpen = true"
                        class="lg:hidden min-w-12 min-h-12 inline-flex items-center justify-center rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)] shrink-0"
                        aria-label="Buka menu navigasi"
                    >
                        <x-ui.icon name="menu" class="w-6 h-6" />
                    </button>

                    <div class="min-w-0">
                        <p class="text-sm font-bold text-[var(--color-ink-muted)] truncate">@yield('breadcrumb', $currentMosque->name ?? '')</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('home') }}" target="_blank" rel="noopener" class="hidden sm:inline-flex min-h-11 px-3 items-center gap-1.5 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)]">
                        <x-ui.icon name="tv" class="w-4 h-4" />
                        <span>Lihat Layar TV</span>
                    </a>

                    <form method="POST" action="{{ route('locale.update') }}">
                        @csrf
                        <input type="hidden" name="locale" value="{{ app()->getLocale() === 'id' ? 'en' : 'id' }}">
                        <button type="submit" class="min-h-11 px-3 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] bg-[var(--color-surface)] hover:bg-[var(--color-surface-subtle)]">
                            {{ app()->getLocale() === 'id' ? 'EN' : 'ID' }}
                        </button>
                    </form>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="min-h-11 px-3.5 inline-flex items-center gap-2 text-sm font-bold rounded-[var(--radius-md)] border border-[var(--color-border-strong)] hover:bg-[var(--color-danger-bg)] hover:text-[var(--color-danger-fg)]">
                            <x-ui.icon name="logout" class="w-4 h-4" />
                            <span class="hidden sm:inline">{{ __('masjid.actions.sign_out') }}</span>
                        </button>
                    </form>
                </div>
            </header>

            {{-- Session Idle Guard --}}
            <div
                x-data="idleGuard({{ (int) config('masjid.security.idle_timeout_minutes', 30) }}, '{{ route('admin.dashboard') }}')"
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
</body>
</html>

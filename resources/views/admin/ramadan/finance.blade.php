@extends('layouts.admin')

@section('title', __('masjid.nav.ramadan_finance'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.ramadan_finance')"
        description="Total penerimaan Infak Buka Bersama, Infak Tarawih, Infak Jumat, dan Zakat Fitrah bersumber langsung dari Buku Kas berstatus diposting (tanpa Zakat Maal)."
    >
        <x-slot:actions>
            @if (auth()->user()->hasPermission('finance.manage', $currentMosque->id))
                <x-ui.button variant="secondary" :href="route('admin.finance.entries.index')">Catat di Buku Kas</x-ui.button>
            @endif
            <x-ui.button :href="route('admin.finance.reports.index')">Kelola Laporan Publik</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @foreach ($summary as $row)
            <section class="admin-card space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <h3>{{ $row['name'] }}</h3>
                    <span class="font-mono text-xs text-[var(--color-ink-muted)]">{{ $row['code'] }}</span>
                </div>
                <p class="kpi-number text-[var(--color-brand-primary)]">{{ $row['formatted_total'] }}</p>
                <p class="text-sm text-[var(--color-ink-secondary)]">
                    Status laporan TV:
                    @if ($row['approved_report_id'])
                        <x-ui.badge status="published" label="Disetujui untuk TV" />
                    @else
                        <x-ui.badge status="pending_verification" label="Belum Dipublikasikan" />
                    @endif
                </p>
            </section>
        @endforeach
    </div>
@endsection

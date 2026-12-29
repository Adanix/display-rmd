@extends('layouts.admin')

@section('title', __('masjid.nav.finance_reports'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.finance_reports')"
        description="Laporan dihitung otomatis dari entri buku kas berstatus diposting. Hanya laporan yang disetujui dan dipublikasikan yang tampil di TV."
    />

    @if ($canManageReports)
        <x-admin.form-section title="Susun Laporan Periode Baru">
            <form method="POST" action="{{ route('admin.finance.reports.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                @csrf
                <x-ui.input name="period_label" label="Label Periode" required help="Contoh: Laporan Kas Desember 2026" />
                <x-ui.select name="period_type" label="Jenis Periode" :options="['weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'custom' => 'Kustom (maks 366 hari)']" required />
                <x-ui.select name="fund_account_id" label="Cakupan Rekening" placeholder="Semua Rekening" :options="$accounts->pluck('name', 'id')->all()" />
                <x-ui.input name="period_start" label="Mulai Tanggal" type="date" :value="now($currentMosque->timezone)->startOfMonth()->format('Y-m-d')" required />
                <x-ui.input name="period_end" label="Sampai Tanggal" type="date" :value="now($currentMosque->timezone)->format('Y-m-d')" required />
                <div class="md:col-span-2 lg:col-span-5 flex justify-end">
                    <x-ui.button type="submit" icon="plus">Hitung & Buat Draf Laporan</x-ui.button>
                </div>
            </form>
        </x-admin.form-section>
    @endif

    <x-ui.data-table caption="Daftar laporan keuangan masjid" :isEmpty="$reports->isEmpty()" emptyTitle="Belum ada laporan keuangan" emptyDescription="Susun laporan periode dari buku kas diposting lalu setujui untuk tampil di layar TV.">
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Periode</th>
                <th class="px-4 py-3 text-right">Saldo Awal</th>
                <th class="px-4 py-3 text-right">Pemasukan</th>
                <th class="px-4 py-3 text-right">Pengeluaran</th>
                <th class="px-4 py-3 text-right">Saldo Akhir</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($reports as $report)
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $report->period_label }} (v{{ $report->version }})</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $report->period_start->format('d M Y') }} – {{ $report->period_end->format('d M Y') }}</p>
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ \App\Support\IdrFormatter::format((string) $report->opening_balance) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums text-[var(--color-success-fg)] font-bold">{{ \App\Support\IdrFormatter::format((string) $report->total_income) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums text-[var(--color-danger-fg)]">{{ \App\Support\IdrFormatter::format((string) $report->total_expense) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums font-bold">{{ \App\Support\IdrFormatter::format((string) $report->closing_balance) }}</td>
                    <td class="px-4 py-3"><x-ui.badge :status="$report->status" /></td>
                    <td class="px-4 py-3">
                        @if ($canManageReports && $report->status !== 'published')
                            <div class="flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('admin.finance.reports.publish', $report) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm">Setujui &amp; Publikasikan ke TV</x-ui.button>
                                </form>
                                <form
                                    method="POST"
                                    action="{{ route('admin.finance.reports.destroy', $report) }}"
                                    data-confirm-title="Hapus Draf Laporan?"
                                    data-confirm-message="Hapus draf laporan {{ $report->period_label }}?"
                                    data-confirm-button="Ya, Hapus Draf"
                                    data-confirm-tone="danger"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="danger">Hapus Draf</x-ui.button>
                                </form>
                            </div>
                        @elseif ($report->status === 'published')
                            <span class="text-xs text-[var(--color-ink-muted)]">Dipublikasikan {{ $report->published_at?->setTimezone($currentMosque->timezone)->format('d M Y') }}</span>
                        @else
                            <span class="text-xs text-[var(--color-ink-muted)]">Draf</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($reports as $report)
                <div class="admin-card space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-bold">{{ $report->period_label }}</p>
                        <x-ui.badge :status="$report->status" />
                    </div>
                    <p class="text-lg font-bold tabular-nums">Saldo Akhir: {{ \App\Support\IdrFormatter::format((string) $report->closing_balance) }}</p>
                    <p class="text-sm text-[var(--color-ink-secondary)]">Masuk: {{ \App\Support\IdrFormatter::format((string) $report->total_income) }} · Keluar: {{ \App\Support\IdrFormatter::format((string) $report->total_expense) }}</p>
                    @if ($canManageReports && $report->status !== 'published')
                        <div class="flex flex-wrap gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                            <form method="POST" action="{{ route('admin.finance.reports.publish', $report) }}">
                                @csrf
                                <x-ui.button type="submit" size="sm">Setujui &amp; Publikasikan</x-ui.button>
                            </form>
                            <form
                                method="POST"
                                action="{{ route('admin.finance.reports.destroy', $report) }}"
                                data-confirm-title="Hapus Draf Laporan?"
                                data-confirm-message="Hapus draf laporan {{ $report->period_label }}?"
                                data-confirm-button="Ya, Hapus Draf"
                                data-confirm-tone="danger"
                            >
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="sm" variant="danger">Hapus Draf</x-ui.button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $reports->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

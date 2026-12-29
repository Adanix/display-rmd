@extends('layouts.admin')

@section('title', __('masjid.nav.finance_annual_summaries'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.finance_annual_summaries')"
        description="Input manual Total Pemasukan & Total Pengeluaran setiap bulan. Saldo Akhir bersifat berkelanjutan (perpetual), terisi otomatis dari saldo terakhir namun tetap dapat diubah manual sesuai perhitungan Bendahara (independen dari Buku Kas). Slide tampil sebelum Laporan Keuangan Masjid."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.finance.entries.index')">{{ __('masjid.nav.finance_entries') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.form-section
        title="Tambah Rekap Saldo Bulanan"
        description="Total Pemasukan dan Total Pengeluaran diperbarui tiap bulan. Saldo Akhir bersifat perpetual (berkelanjutan tanpa tahun di Layar TV) dan dapat Anda perbarui manual kapan saja."
    >
        <form method="POST" action="{{ route('admin.finance.annual-summaries.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @csrf

            <x-ui.select
                name="month"
                label="Bulan"
                :options="$monthOptions"
                :value="$currentMonth"
                required
            />
            <x-ui.input
                name="year"
                label="Tahun"
                type="number"
                min="2000"
                max="2100"
                :value="$currentYear"
                required
            />
            <x-ui.input
                name="title"
                label="Judul / Label Periode (Opsional)"
                placeholder="Misal: Rekap Kas {{ $monthOptions[$currentMonth] }} {{ $currentYear }}"
            />

            <x-ui.input
                name="total_income"
                label="Total Pemasukan Bulan Ini (Rp / IDR)"
                placeholder="Rp. 0"
                inputmode="numeric"
                autocomplete="off"
                x-data="idrCurrencyInput()"
                x-on:input="onInput()"
                x-on:keydown="onKeydown($event)"
                required
                help="Diperbarui manual setiap bulan."
            />
            <x-ui.input
                name="total_expense"
                label="Total Pengeluaran Bulan Ini (Rp / IDR)"
                placeholder="Rp. 0"
                inputmode="numeric"
                autocomplete="off"
                x-data="idrCurrencyInput()"
                x-on:input="onInput()"
                x-on:keydown="onKeydown($event)"
                required
                help="Diperbarui manual setiap bulan."
            />
            <x-ui.input
                name="closing_balance"
                label="Saldo Akhir Perpetual (Rp / IDR)"
                :value="$latestClosingBalance"
                placeholder="Rp. 0"
                inputmode="text"
                autocomplete="off"
                x-data="idrCurrencyInput({ allowNegative: true })"
                x-on:input="onInput()"
                x-on:keydown="onKeydown($event)"
                required
                help="Terisi otomatis dari saldo terakhir & dapat diubah manual (boleh negatif, tanpa tahun di TV)."
            />

            <div class="md:col-span-2 lg:col-span-3">
                <x-ui.textarea
                    name="notes"
                    label="Catatan Bendahara (Opsional)"
                    rows="2"
                    maxlength="300"
                    placeholder="Misal: Termasuk kas operasional dan dana cadangan pembangunan."
                />
            </div>

            <div class="md:col-span-2 lg:col-span-3 flex flex-wrap items-center justify-between gap-4 pt-2 border-t border-[var(--color-border-subtle)]">
                <label class="inline-flex items-center gap-2.5 min-h-11 cursor-pointer">
                    <input type="checkbox" name="show_on_tv" value="1" @checked(old('show_on_tv', true)) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="text-sm font-bold">Tampilkan di Layar TV (Slide Rekap Saldo)</span>
                </label>
                <x-ui.button type="submit" icon="plus">Simpan &amp; Publikasikan ke TV</x-ui.button>
            </div>
        </form>
    </x-admin.form-section>

    <x-ui.data-table
        caption="Daftar rekap saldo keuangan bulanan"
        :isEmpty="$summaries->isEmpty()"
        emptyTitle="Belum ada rekap saldo"
        emptyDescription="Tambahkan rekap bulan {{ $monthOptions[$currentMonth] }} {{ $currentYear }} melalui formulir di atas agar slide Rekap Saldo tampil di Layar TV."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Periode &amp; Label</th>
                <th class="px-4 py-3 text-right">Total Pemasukan</th>
                <th class="px-4 py-3 text-right">Total Pengeluaran</th>
                <th class="px-4 py-3 text-right">Saldo Akhir (Perpetual)</th>
                <th class="px-4 py-3">Status TV</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($summaries as $summary)
                @php
                    $isCurrentPeriod = $summary->year === $currentYear && $summary->month === $currentMonth;
                @endphp
                <tr>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-base">{{ $summary->periodLabel() }}</span>
                            @if ($isCurrentPeriod)
                                <x-ui.badge status="success" label="Bulan Ini" />
                            @else
                                <x-ui.badge status="archived" label="Arsip" />
                            @endif
                        </div>
                        <p class="text-sm font-medium text-[var(--color-ink-secondary)]">{{ $summary->displayLabel() }}</p>
                        @if ($summary->notes)
                            <p class="text-xs text-[var(--color-ink-muted)] mt-0.5 max-w-md">{{ $summary->notes }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right font-bold tabular-nums whitespace-nowrap text-[var(--color-success-fg)]">
                        {{ \App\Support\IdrFormatter::format((string) $summary->total_income) }}
                    </td>
                    <td class="px-4 py-3 text-right font-bold tabular-nums whitespace-nowrap text-[var(--color-danger-fg)]">
                        {{ \App\Support\IdrFormatter::format((string) $summary->total_expense) }}
                    </td>
                    <td class="px-4 py-3 text-right font-bold tabular-nums whitespace-nowrap text-[var(--color-ink-primary)]">
                        {{ \App\Support\IdrFormatter::format((string) $summary->closing_balance) }}
                    </td>
                    <td class="px-4 py-3">
                        <x-ui.badge :status="$summary->show_on_tv ? 'visible' : 'hidden'" />
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-2">
                            <div x-data="confirmModal(false)">
                                <x-ui.button size="sm" variant="subtle" @click="show($event)">Ubah</x-ui.button>
                                <x-ui.modal :name="'edit_annual_'.$summary->id" title="Ubah Rekap Saldo {{ $summary->periodLabel() }}">
                                    <form id="editAnnualForm_{{ $summary->id }}" method="POST" action="{{ route('admin.finance.annual-summaries.update', $summary) }}" class="space-y-3">
                                        @csrf
                                        @method('PUT')
                                        <div class="grid grid-cols-2 gap-3">
                                            <x-ui.select :id="'edit_month_'.$summary->id" name="month" label="Bulan" :options="$monthOptions" :value="$summary->month" required />
                                            <x-ui.input :id="'edit_year_'.$summary->id" name="year" label="Tahun" type="number" min="2000" max="2100" :value="$summary->year" required />
                                        </div>
                                        <x-ui.input :id="'edit_title_'.$summary->id" name="title" label="Judul / Label Periode (Opsional)" :value="$summary->title" placeholder="Misal: Rekap Kas {{ $summary->periodLabel() }}" />
                                        <x-ui.input
                                            :id="'edit_income_'.$summary->id"
                                            name="total_income"
                                            label="Total Pemasukan Bulan Ini (Rp / IDR)"
                                            :value="(string) $summary->total_income"
                                            inputmode="numeric"
                                            autocomplete="off"
                                            x-data="idrCurrencyInput()"
                                            x-on:input="onInput()"
                                            x-on:keydown="onKeydown($event)"
                                            required
                                        />
                                        <x-ui.input
                                            :id="'edit_expense_'.$summary->id"
                                            name="total_expense"
                                            label="Total Pengeluaran Bulan Ini (Rp / IDR)"
                                            :value="(string) $summary->total_expense"
                                            inputmode="numeric"
                                            autocomplete="off"
                                            x-data="idrCurrencyInput()"
                                            x-on:input="onInput()"
                                            x-on:keydown="onKeydown($event)"
                                            required
                                        />
                                        <x-ui.input
                                            :id="'edit_balance_'.$summary->id"
                                            name="closing_balance"
                                            label="Saldo Akhir Perpetual (Rp / IDR)"
                                            :value="(string) $summary->closing_balance"
                                            inputmode="text"
                                            autocomplete="off"
                                            x-data="idrCurrencyInput({ allowNegative: true })"
                                            x-on:input="onInput()"
                                            x-on:keydown="onKeydown($event)"
                                            required
                                            help="Diisi manual sesuai perhitungan Bendahara (tampil tanpa tahun di TV)."
                                        />
                                        <x-ui.textarea :id="'edit_notes_'.$summary->id" name="notes" label="Catatan Bendahara (Opsional)" rows="2" maxlength="300" :value="$summary->notes" />
                                        <label class="inline-flex items-center gap-2.5 min-h-11 cursor-pointer">
                                            <input type="checkbox" name="show_on_tv" value="1" @checked($summary->show_on_tv) class="w-5 h-5 accent-[var(--color-brand-primary)]">
                                            <span class="text-sm font-bold">Tampilkan di Layar TV</span>
                                        </label>
                                    </form>
                                    <x-slot:footer>
                                        <x-ui.button variant="secondary" @click="close()">Batal</x-ui.button>
                                        <x-ui.button type="submit" form="editAnnualForm_{{ $summary->id }}">Simpan Perubahan</x-ui.button>
                                    </x-slot:footer>
                                </x-ui.modal>
                            </div>

                            <form method="POST" action="{{ route('admin.finance.annual-summaries.toggle', $summary) }}">
                                @csrf
                                <x-ui.button type="submit" size="sm" variant="secondary">
                                    {{ $summary->show_on_tv ? __('masjid.actions.hide') : __('masjid.actions.show') }}
                                </x-ui.button>
                            </form>

                            <form
                                method="POST"
                                action="{{ route('admin.finance.annual-summaries.destroy', $summary) }}"
                                data-confirm-title="Hapus Rekap Saldo?"
                                data-confirm-message="Hapus rekap saldo untuk periode {{ $summary->periodLabel() }}?"
                                data-confirm-button="Ya, Hapus"
                                data-confirm-tone="danger"
                            >
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="sm" variant="danger">{{ __('masjid.actions.delete') }}</x-ui.button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($summaries as $summary)
                <div class="admin-card space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="font-bold text-base">{{ $summary->periodLabel() }}</p>
                            @if ($summary->year === $currentYear && $summary->month === $currentMonth)
                                <x-ui.badge status="success" label="Bulan Ini" />
                            @endif
                        </div>
                        <x-ui.badge :status="$summary->show_on_tv ? 'visible' : 'hidden'" />
                    </div>
                    <dl class="grid grid-cols-1 gap-1 text-sm">
                        <div class="flex justify-between gap-2">
                            <dt class="text-[var(--color-ink-muted)]">Total Pemasukan</dt>
                            <dd class="font-bold tabular-nums text-[var(--color-success-fg)]">{{ \App\Support\IdrFormatter::format((string) $summary->total_income) }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-[var(--color-ink-muted)]">Total Pengeluaran</dt>
                            <dd class="font-bold tabular-nums text-[var(--color-danger-fg)]">{{ \App\Support\IdrFormatter::format((string) $summary->total_expense) }}</dd>
                        </div>
                        <div class="flex justify-between gap-2 pt-1 border-t border-[var(--color-border-subtle)]">
                            <dt class="font-bold">Saldo Akhir</dt>
                            <dd class="font-bold tabular-nums text-[var(--color-brand-primary)]">{{ \App\Support\IdrFormatter::format((string) $summary->closing_balance) }}</dd>
                        </div>
                    </dl>
                    @if ($summary->notes)
                        <p class="text-xs text-[var(--color-ink-muted)]">{{ $summary->notes }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                        <form method="POST" action="{{ route('admin.finance.annual-summaries.toggle', $summary) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm" variant="secondary">
                                {{ $summary->show_on_tv ? __('masjid.actions.hide') : __('masjid.actions.show') }}
                            </x-ui.button>
                        </form>
                        <form
                            method="POST"
                            action="{{ route('admin.finance.annual-summaries.destroy', $summary) }}"
                            data-confirm-title="Hapus Rekap Saldo?"
                            data-confirm-message="Hapus rekap saldo untuk periode {{ $summary->periodLabel() }}?"
                            data-confirm-button="Ya, Hapus"
                            data-confirm-tone="danger"
                        >
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" size="sm" variant="danger">{{ __('masjid.actions.delete') }}</x-ui.button>
                        </form>
                    </div>
                </div>
            @endforeach
        </x-slot:mobile>
    </x-ui.data-table>
@endsection

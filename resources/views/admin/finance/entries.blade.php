@extends('layouts.admin')

@section('title', __('masjid.nav.finance_entries'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.finance_entries')"
        description="Slide #2 TV otomatis mengambil 5 transaksi Pemasukan & 5 transaksi Pengeluaran terbaru berstatus diposting beserta total keseluruhan. Entri diposting bersifat permanen; perbaikan melalui pembalikan (reversal)."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.finance.reports.index')">{{ __('masjid.nav.finance_reports') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.form-section title="Catat Entri Kas Baru">
        <form method="POST" action="{{ route('admin.finance.entries.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">

            <x-ui.select name="fund_account_id" label="Rekening Dana" :options="$activeAccounts->pluck('name', 'id')->all()" required />
            <x-ui.select name="entry_type" label="Jenis Transaksi" :options="['income' => 'Pemasukan (Infak / Penerimaan)', 'expense' => 'Pengeluaran', 'opening_balance' => 'Saldo Awal Terverifikasi']" required />
            <x-ui.input name="amount" label="Nominal (Rp / IDR)" required help="Contoh: 1500000 atau 1.500.000" />
            <x-ui.input name="occurred_at" label="Tanggal & Waktu Transaksi" type="datetime-local" :value="now($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
            <x-ui.input name="reference" label="Nomor Referensi / Kwitansi (Opsional)" />
            <x-ui.input name="counterparty_label" label="Nama Donatur / Pihak (Privat secara baku)" />
            <x-ui.input name="description" label="Keterangan Transaksi (Tampil di Tabel TV)" required class="md:col-span-2" />
            <x-ui.select name="attachment_media_id" label="Lampiran Kwitansi Privat (Opsional)" placeholder="-- Tanpa lampiran --" :options="$receiptMedia->pluck('title', 'id')->all()" />

            <div class="md:col-span-2 lg:col-span-3 flex flex-wrap items-center justify-between gap-4 pt-2 border-t border-[var(--color-border-subtle)]">
                <div class="flex flex-wrap gap-4">
                    <label class="inline-flex items-center gap-2.5 min-h-11 cursor-pointer">
                        <input type="checkbox" name="public_donor_consent" value="1" class="w-5 h-5 accent-[var(--color-brand-primary)]">
                        <span class="text-sm font-bold">Persetujuan tampilkan nama donatur (baku: privat)</span>
                    </label>
                    @if (auth()->user()->hasPermission('finance.post', $currentMosque->id))
                        <label class="inline-flex items-center gap-2.5 min-h-11 cursor-pointer">
                            <input type="checkbox" name="post_immediately" value="1" class="w-5 h-5 accent-[var(--color-brand-primary)]">
                            <span class="text-sm font-bold">Langsung Posting &amp; Perbarui Layar TV</span>
                        </label>
                    @endif
                </div>
                <x-ui.button type="submit" icon="plus">Simpan Entri Kas</x-ui.button>
            </div>
        </form>
    </x-admin.form-section>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('admin.finance.entries.index') }}" class="admin-card grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <x-ui.input name="q" label="Cari Keterangan / Ref" :value="request('q')" />
        <x-ui.select name="entry_type" label="Jenis" placeholder="Semua jenis" :value="request('entry_type')" :options="['income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'opening_balance' => 'Saldo Awal', 'reversal' => 'Pembalikan']" />
        <x-ui.select name="fund_account_id" label="Rekening Dana" placeholder="Semua rekening" :value="request('fund_account_id')" :options="$accounts->pluck('name', 'id')->all()" />
        <x-ui.select name="status" label="Status" placeholder="Semua status" :value="request('status')" :options="['draft' => 'Draf', 'posted' => 'Diposting', 'reversed' => 'Dibalik']" />
        <div class="flex gap-2">
            <x-ui.button type="submit" class="flex-1">{{ __('masjid.actions.filter') }}</x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.finance.entries.index')">{{ __('masjid.actions.reset') }}</x-ui.button>
        </div>
    </form>

    <x-ui.data-table
        caption="Buku kas masjid"
        :isEmpty="$entries->isEmpty()"
        emptyTitle="Belum ada catatan transaksi"
        emptyDescription="Mulai dengan mencatat saldo awal terverifikasi atau pemasukan/pengeluaran melalui formulir di atas."
    >
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Tanggal</th>
                <th class="px-4 py-3">Rekening &amp; Keterangan</th>
                <th class="px-4 py-3">Jenis</th>
                <th class="px-4 py-3 text-right">Jumlah</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($entries as $entry)
                <tr>
                    <td class="px-4 py-3 tabular-nums whitespace-nowrap">{{ $entry->occurred_at->setTimezone($currentMosque->timezone)->format('d M Y H:i') }}</td>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $entry->description }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $entry->fundAccount->name }} @if($entry->reference) · Ref: {{ $entry->reference }} @endif</p>
                        @if ($entry->reversal_reason)
                            <p class="text-xs text-[var(--color-danger-fg)]">Alasan pembalikan: {{ $entry->reversal_reason }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ $entry->entry_type->label() }}</td>
                    <td class="px-4 py-3 text-right font-bold tabular-nums whitespace-nowrap">{{ \App\Support\IdrFormatter::format((string) $entry->amount) }}</td>
                    <td class="px-4 py-3"><x-ui.badge :status="$entry->status->value" /></td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-2">
                            @if ($entry->status === \App\Enums\FinanceEntryStatus::Draft)
                                <div x-data="confirmModal(false)">
                                    <x-ui.button size="sm" variant="subtle" @click="show($event)">Ubah Draf</x-ui.button>
                                    <x-ui.modal :name="'edit_'.$entry->id" title="Ubah Draf Entri Kas">
                                        <form id="editForm_{{ $entry->id }}" method="POST" action="{{ route('admin.finance.entries.update', $entry) }}" class="space-y-3">
                                            @csrf
                                            @method('PUT')
                                            <x-ui.select name="fund_account_id" label="Rekening Dana" :value="$entry->fund_account_id" :options="$activeAccounts->pluck('name', 'id')->all()" required />
                                            <x-ui.select name="entry_type" label="Jenis Transaksi" :value="$entry->entry_type->value" :options="['income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'opening_balance' => 'Saldo Awal']" required />
                                            <x-ui.input name="amount" label="Nominal (IDR)" :value="number_format((float) $entry->amount, 0, '', '')" required />
                                            <x-ui.input name="occurred_at" label="Tanggal & Waktu" type="datetime-local" :value="$entry->occurred_at->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
                                            <x-ui.input name="description" label="Keterangan" :value="$entry->description" required />
                                            <x-ui.input name="reference" label="Referensi" :value="$entry->reference" />
                                        </form>
                                        <x-slot:footer>
                                            <x-ui.button variant="secondary" @click="close()">Batal</x-ui.button>
                                            <x-ui.button type="submit" form="editForm_{{ $entry->id }}">Simpan Perubahan</x-ui.button>
                                        </x-slot:footer>
                                    </x-ui.modal>
                                </div>
                                @if (auth()->user()->hasPermission('finance.post', $currentMosque->id))
                                    <form method="POST" action="{{ route('admin.finance.entries.post', $entry) }}">
                                        @csrf
                                        <x-ui.button type="submit" size="sm">{{ __('masjid.actions.post_entry') }}</x-ui.button>
                                    </form>
                                @endif
                                <form
                                    method="POST"
                                    action="{{ route('admin.finance.entries.destroy', $entry) }}"
                                    data-confirm-title="Hapus Draf Transaksi?"
                                    data-confirm-message="Hapus draf transaksi {{ $entry->description }}? Tindakan ini tidak dapat dibatalkan."
                                    data-confirm-button="Ya, Hapus Draf"
                                    data-confirm-tone="danger"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="danger">Hapus Draf</x-ui.button>
                                </form>
                            @elseif ($entry->status === \App\Enums\FinanceEntryStatus::Posted && $entry->entry_type !== \App\Enums\FinanceEntryType::Reversal && auth()->user()->hasPermission('finance.post', $currentMosque->id))
                                <div x-data="confirmModal(false)">
                                    <x-ui.button size="sm" variant="secondary" @click="show($event)">{{ __('masjid.actions.reverse_entry') }}</x-ui.button>
                                    <x-ui.modal :name="'rev_'.$entry->id" title="Buat Pembalikan Entri Terposting">
                                        <p class="text-sm text-[var(--color-ink-secondary)]">
                                            {{ __('masjid.messages.finance_locked') }}
                                        </p>
                                        <form id="revForm_{{ $entry->id }}" method="POST" action="{{ route('admin.finance.entries.reverse', $entry) }}" class="space-y-4">
                                            @csrf
                                            <x-ui.textarea name="reversal_reason" label="Alasan Pembalikan (Wajib, minimal 10 karakter)" rows="3" required />
                                        </form>
                                        <x-slot:footer>
                                            <x-ui.button variant="secondary" @click="close()">Batal</x-ui.button>
                                            <x-ui.button type="submit" form="revForm_{{ $entry->id }}" variant="danger">Konfirmasi Pembalikan</x-ui.button>
                                        </x-slot:footer>
                                    </x-ui.modal>
                                </div>
                            @else
                                <span class="text-xs text-[var(--color-ink-muted)]">Terkunci (Audit)</span>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($entries as $entry)
                <div class="admin-card space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold">{{ $entry->description }}</p>
                        <x-ui.badge :status="$entry->status->value" />
                    </div>
                    <p class="text-lg font-bold tabular-nums text-[var(--color-brand-primary)]">{{ \App\Support\IdrFormatter::format((string) $entry->amount) }}</p>
                    <p class="text-sm text-[var(--color-ink-muted)]">{{ $entry->entry_type->label() }} · {{ $entry->fundAccount->name }} · {{ $entry->occurred_at->setTimezone($currentMosque->timezone)->format('d M Y') }}</p>
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $entries->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

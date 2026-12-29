@extends('layouts.admin')

@section('title', __('masjid.nav.finance_entries'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.finance_entries')"
        description="Transaksi yang disimpan langsung diposting dan tampil di Slide Tabel Kas TV (5 Pemasukan & 5 Pengeluaran terbaru yang simpel). Rekap Total & Saldo Akhir tahunan dikelola manual di menu Rekap Saldo Tahunan. Entri diposting bersifat permanen; perbaikan melalui pembalikan (reversal)."
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.finance.annual-summaries.index')">{{ __('masjid.nav.finance_annual_summaries') }}</x-ui.button>
            <x-ui.button variant="secondary" :href="route('admin.finance.reports.index')">{{ __('masjid.nav.finance_reports') }}</x-ui.button>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.form-section title="Catat Entri Kas Baru">
        <form
            method="POST"
            action="{{ route('admin.finance.entries.store') }}"
            x-data="{
                entryType: @js(old('entry_type', 'income')),
                descriptionLabel() {
                    if (this.entryType === 'expense') {
                        return 'Nama Pengeluaran';
                    }
                    if (this.entryType === 'opening_balance') {
                        return 'Keterangan Saldo Awal';
                    }
                    return 'Nama Pemasukan';
                },
                descriptionPlaceholder() {
                    if (this.entryType === 'expense') {
                        return 'Misal: Bayar listrik & air';
                    }
                    if (this.entryType === 'opening_balance') {
                        return 'Misal: Saldo awal kas masjid';
                    }
                    return 'Misal: Infaq Jumat';
                },
            }"
            class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4"
        >
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">

            <x-ui.select
                name="entry_type"
                label="Jenis Transaksi"
                x-model="entryType"
                :options="['income' => 'Pemasukan (Infak / Penerimaan)', 'expense' => 'Pengeluaran', 'opening_balance' => 'Saldo Awal Terverifikasi']"
                required
            />
            <x-ui.input
                name="amount"
                label="Nominal (Rp / IDR)"
                placeholder="Rp. 10.000"
                inputmode="numeric"
                autocomplete="off"
                x-data="idrCurrencyInput()"
                x-on:input="onInput()"
                x-on:keydown="onKeydown($event)"
                required
                help="Format otomatis saat diketik (misal: Rp. 10.000)"
            />
            <x-ui.input
                name="occurred_at"
                label="Tanggal & Waktu Transaksi"
                type="datetime-local"
                :value="now($currentMosque->timezone)->format('Y-m-d\TH:i')"
                required
            />

            <div class="md:col-span-2 lg:col-span-3 flex flex-col gap-1.5 min-w-0">
                <label for="field_description" class="text-[15px] font-bold text-[var(--color-ink-primary)]">
                    <span x-text="descriptionLabel()">Nama Pemasukan</span>
                    <span class="text-[var(--color-danger-fg)]" aria-hidden="true">*</span>
                </label>
                <textarea
                    id="field_description"
                    name="description"
                    rows="3"
                    maxlength="240"
                    placeholder="Misal: Infaq Jumat"
                    x-bind:placeholder="descriptionPlaceholder()"
                    required
                    @if ($errors->first('description')) aria-invalid="true" aria-describedby="field_description_error" @endif
                    class="w-full px-3.5 py-2.5 text-base bg-[var(--color-surface)] text-[var(--color-ink-primary)] border rounded-[var(--radius-md)] transition-colors disabled:bg-[var(--color-neutral-bg)] disabled:cursor-not-allowed {{ $errors->first('description') ? 'border-[var(--color-danger-fg)] bg-[var(--color-danger-bg)]/30' : 'border-[var(--color-border-strong)] focus:border-[var(--color-brand-primary)]' }}"
                >{{ old('description') }}</textarea>
                @if ($errors->first('description'))
                    <p id="field_description_error" role="alert" class="text-sm font-bold text-[var(--color-danger-fg)]">{{ $errors->first('description') }}</p>
                @endif
            </div>

            <div class="md:col-span-2 lg:col-span-3 flex flex-wrap items-center justify-between gap-4 pt-2 border-t border-[var(--color-border-subtle)]">
                <p class="text-sm text-[var(--color-ink-muted)]">
                    Transaksi yang disimpan otomatis diposting dan langsung tampil pada Layar TV.
                </p>
                <x-ui.button type="submit" icon="plus">Simpan &amp; Posting ke TV</x-ui.button>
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
                                            <x-ui.select :id="'edit_type_'.$entry->id" name="entry_type" label="Jenis Transaksi" :value="$entry->entry_type->value" :options="['income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'opening_balance' => 'Saldo Awal']" required />
                                            <x-ui.input
                                                :id="'edit_amount_'.$entry->id"
                                                name="amount"
                                                label="Nominal (Rp / IDR)"
                                                :value="\App\Support\IdrFormatter::formatDigits((string) $entry->amount)"
                                                placeholder="Rp. 10.000"
                                                inputmode="numeric"
                                                autocomplete="off"
                                                x-data="idrCurrencyInput()"
                                                x-on:input="onInput()"
                                                x-on:keydown="onKeydown($event)"
                                                required
                                            />
                                            <x-ui.input :id="'edit_occurred_at_'.$entry->id" name="occurred_at" label="Tanggal & Waktu" type="datetime-local" :value="$entry->occurred_at->setTimezone($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
                                            <x-ui.textarea :id="'edit_description_'.$entry->id" name="description" label="Nama Pemasukan / Keterangan" rows="3" maxlength="240" :value="$entry->description" required />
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
                    @if ($entry->status === \App\Enums\FinanceEntryStatus::Draft)
                        <div class="flex flex-wrap gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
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
                        </div>
                    @elseif ($entry->status === \App\Enums\FinanceEntryStatus::Posted && $entry->entry_type !== \App\Enums\FinanceEntryType::Reversal && auth()->user()->hasPermission('finance.post', $currentMosque->id))
                        <div class="pt-2 border-t border-[var(--color-border-subtle)]" x-data="confirmModal(false)">
                            <x-ui.button size="sm" variant="secondary" @click="show($event)">{{ __('masjid.actions.reverse_entry') }}</x-ui.button>
                            <x-ui.modal :name="'rev_mobile_'.$entry->id" title="Buat Pembalikan Entri Terposting">
                                <p class="text-sm text-[var(--color-ink-secondary)]">
                                    {{ __('masjid.messages.finance_locked') }}
                                </p>
                                <form id="revMobileForm_{{ $entry->id }}" method="POST" action="{{ route('admin.finance.entries.reverse', $entry) }}" class="space-y-4">
                                    @csrf
                                    <x-ui.textarea :id="'rev_mobile_reason_'.$entry->id" name="reversal_reason" label="Alasan Pembalikan (Wajib, minimal 10 karakter)" rows="3" required />
                                </form>
                                <x-slot:footer>
                                    <x-ui.button variant="secondary" @click="close()">Batal</x-ui.button>
                                    <x-ui.button type="submit" form="revMobileForm_{{ $entry->id }}" variant="danger">Konfirmasi Pembalikan</x-ui.button>
                                </x-slot:footer>
                            </x-ui.modal>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $entries->links() }}</x-slot:pagination>
    </x-ui.data-table>
@endsection

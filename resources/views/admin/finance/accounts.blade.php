@extends('layouts.admin')

@section('title', __('masjid.nav.fund_accounts'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.fund_accounts')"
        description="Kelola pos dana masjid. Rekening yang sudah memiliki riwayat transaksi tidak dapat dihapus, hanya dapat dinonaktifkan."
    />

    <x-admin.form-section title="Tambah Rekening Dana Baru">
        <form method="POST" action="{{ route('admin.finance.accounts.store') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
            @csrf
            <x-ui.input name="code" label="Kode Pos (Unik)" required help="Contoh: KAS-RENOV-2" />
            <x-ui.input name="name" label="Nama Pos Dana" required />
            <x-ui.select name="category" label="Kategori" :options="[
                'operational' => 'Kas Operasional / Takmir',
                'development' => 'Kas Pembangunan / Renovasi',
                'social' => 'Kas Sosial / Santunan',
                'ziswaf' => 'ZISWAF',
                'ramadan_iftar' => 'Infak Buka Bersama Ramadhan',
                'ramadan_tarawih' => 'Infak Tarawih Ramadhan',
                'friday_infak' => 'Infak Jumat',
                'zakat_fitrah' => 'Zakat Fitrah',
                'other' => 'Lainnya',
            ]" required />
            <x-ui.input name="target_amount" label="Target Dana IDR (Opsional)" help="Hanya untuk kas pembangunan resmi." />

            <label class="md:col-span-2 flex items-center gap-3 min-h-11 cursor-pointer">
                <input type="checkbox" name="show_on_tv" value="1" checked class="w-5 h-5 accent-[var(--color-brand-primary)]">
                <span class="font-bold text-[15px]">Izinkan ringkasan tampil pada laporan publik TV</span>
            </label>

            <div class="md:col-span-2 flex justify-end">
                <x-ui.button type="submit" icon="plus">Simpan Rekening Dana</x-ui.button>
            </div>
        </form>
    </x-admin.form-section>

    <x-ui.data-table caption="Daftar rekening dana masjid" :isEmpty="$accounts->isEmpty()">
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Kode & Nama</th>
                <th class="px-4 py-3">Kategori</th>
                <th class="px-4 py-3">Target</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Pengaturan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($accounts as $account)
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $account->name }}</p>
                        <p class="text-sm font-mono text-[var(--color-ink-muted)]">{{ $account->code }} · {{ $account->entries_count }} entri</p>
                    </td>
                    <td class="px-4 py-3">{{ \Illuminate\Support\Facades\Lang::has('masjid.fund_categories.'.$account->category) ? __('masjid.fund_categories.'.$account->category) : ucfirst(str_replace('_', ' ', $account->category)) }}</td>
                    <td class="px-4 py-3 tabular-nums">{{ $account->target_amount ? \App\Support\IdrFormatter::format((string) $account->target_amount) : '-' }}</td>
                    <td class="px-4 py-3"><x-ui.badge :status="$account->is_active ? 'active' : 'archived'" :label="$account->is_active ? 'Aktif' : 'Nonaktif'" /></td>
                    <td class="px-4 py-3">
                        <form method="POST" action="{{ route('admin.finance.accounts.update', $account) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="name" value="{{ $account->name }}">
                            <input type="text" name="target_amount" value="{{ $account->target_amount }}" placeholder="Target IDR" aria-label="Target dana" class="w-36 min-h-11 px-2.5 border border-[var(--color-border-strong)] rounded text-sm">
                            <label class="inline-flex items-center gap-1.5 text-sm">
                                <input type="checkbox" name="is_active" value="1" @checked($account->is_active) class="w-4 h-4"> Aktif
                            </label>
                            <label class="inline-flex items-center gap-1.5 text-sm">
                                <input type="checkbox" name="show_on_tv" value="1" @checked($account->show_on_tv) class="w-4 h-4"> TV
                            </label>
                            <x-ui.button type="submit" size="sm" variant="secondary">Simpan</x-ui.button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($accounts as $account)
                <div class="admin-card space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-bold">{{ $account->name }}</p>
                        <x-ui.badge :status="$account->is_active ? 'active' : 'archived'" :label="$account->is_active ? 'Aktif' : 'Nonaktif'" />
                    </div>
                    <p class="text-sm text-[var(--color-ink-muted)]">{{ $account->code }} · {{ $account->entries_count }} transaksi</p>
                    <form method="POST" action="{{ route('admin.finance.accounts.update', $account) }}" class="flex flex-wrap items-center gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="name" value="{{ $account->name }}">
                        <input type="text" name="target_amount" value="{{ $account->target_amount }}" placeholder="Target IDR" aria-label="Target dana" class="w-36 min-h-10 px-2.5 border border-[var(--color-border-strong)] rounded text-sm">
                        <label class="inline-flex items-center gap-1.5 text-sm">
                            <input type="checkbox" name="is_active" value="1" @checked($account->is_active) class="w-4 h-4"> Aktif
                        </label>
                        <label class="inline-flex items-center gap-1.5 text-sm">
                            <input type="checkbox" name="show_on_tv" value="1" @checked($account->show_on_tv) class="w-4 h-4"> TV
                        </label>
                        <x-ui.button type="submit" size="sm" variant="secondary">Simpan</x-ui.button>
                    </form>
                </div>
            @endforeach
        </x-slot:mobile>
    </x-ui.data-table>
@endsection

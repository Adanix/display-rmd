@extends('layouts.admin')

@section('title', __('masjid.nav.donation_instructions'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.donation_instructions')"
        description="QRIS dan rekening bank hanya bersifat informasi donasi. Memerlukan verifikasi Bendahara dan persetujuan Super Admin sebelum tampil di TV."
    />

    @if (auth()->user()->hasPermission('donation.manage', $currentMosque->id))
        <x-admin.form-section title="Tambah Instruksi Donasi / QRIS">
            <form method="POST" action="{{ route('admin.finance.donation-instructions.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @csrf
                <x-ui.select name="fund_account_id" label="Rekening Dana Tujuan" :options="$accounts->pluck('name', 'id')->all()" required />
                <x-ui.select name="purpose" label="Peruntukan Dana" :options="['operational' => 'Operasional', 'development' => 'Pembangunan', 'social' => 'Sosial', 'ziswaf' => 'ZISWAF', 'ramadan' => 'Ramadhan', 'qurban' => 'Qurban', 'other' => 'Lainnya']" required />
                <x-ui.input name="recipient_name" label="Nama Resmi Penerima / Masjid" required />
                <x-ui.select name="qris_media_id" label="Gambar QRIS Disetujui (Persegi)" placeholder="-- Tanpa gambar QRIS --" :options="$qrisAssets->pluck('title', 'id')->all()" />
                <x-ui.input name="bank_name" label="Nama Bank (Opsional)" />
                <x-ui.input name="account_number" label="Nomor Rekening (Terenkripsi di Server)" />
                <x-ui.input name="account_holder" label="Atas Nama Rekening (Wajib jika no. rekening diisi)" />
                <x-ui.input name="instruction_text" label="Instruksi Singkat untuk Jamaah" value="Pindai QRIS resmi masjid untuk berinfak." />
                <x-ui.input name="starts_at" label="Berlaku Mulai" type="datetime-local" :value="now($currentMosque->timezone)->format('Y-m-d\TH:i')" required />
                <x-ui.input name="ends_at" label="Berlaku Sampai (Opsional)" type="datetime-local" />

                <label class="md:col-span-2 flex items-center gap-3 min-h-11 cursor-pointer">
                    <input type="checkbox" name="is_pinned_qris" value="1" class="w-5 h-5 accent-[var(--color-brand-primary)]">
                    <span class="font-bold text-[15px]">Jadikan QRIS utama yang disematkan (jika fitur pin aktif)</span>
                </label>

                <div class="md:col-span-2 flex justify-end">
                    <x-ui.button type="submit" icon="plus">Simpan Instruksi Donasi</x-ui.button>
                </div>
            </form>
        </x-admin.form-section>
    @endif

    <x-ui.data-table caption="Daftar instruksi donasi dan QRIS" :isEmpty="$instructions->isEmpty()" emptyTitle="Belum ada instruksi donasi">
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Penerima & Peruntukan</th>
                <th class="px-4 py-3">Bank / Rekening</th>
                <th class="px-4 py-3">Status Persetujuan</th>
                <th class="px-4 py-3">Tindakan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($instructions as $inst)
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $inst->recipient_name }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $inst->fundAccount?->name }} · {{ \Illuminate\Support\Facades\Lang::has('masjid.donation_purposes.'.$inst->purpose) ? __('masjid.donation_purposes.'.$inst->purpose) : $inst->purpose }}</p>
                    </td>
                    <td class="px-4 py-3">
                        <p>{{ $inst->bank_name ?: 'QRIS Saja' }}</p>
                        @if ($inst->maskedAccountNumber())
                            <p class="text-sm font-mono">{{ $inst->maskedAccountNumber() }} ({{ $inst->account_holder }})</p>
                        @endif
                    </td>
                    <td class="px-4 py-3"><x-ui.badge :status="$inst->status" /></td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-2">
                            @if ($inst->verified_at === null && auth()->user()->hasPermission('donation.manage', $currentMosque->id))
                                <form method="POST" action="{{ route('admin.finance.donation-instructions.verify', $inst) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm" variant="secondary">{{ __('masjid.actions.verify') }}</x-ui.button>
                                </form>
                            @endif
                            @if ($inst->verified_at !== null && $inst->approved_at === null && auth()->user()->hasPermission('donation.approve', $currentMosque->id))
                                <form method="POST" action="{{ route('admin.finance.donation-instructions.approve', $inst) }}">
                                    @csrf
                                    <x-ui.button type="submit" size="sm">{{ __('masjid.actions.approve') }} & Publikasikan</x-ui.button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($instructions as $inst)
                <div class="admin-card space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-bold">{{ $inst->recipient_name }}</p>
                        <x-ui.badge :status="$inst->status" />
                    </div>
                    <p class="text-sm">{{ $inst->bank_name ?: 'QRIS' }} {{ $inst->maskedAccountNumber() }}</p>
                </div>
            @endforeach
        </x-slot:mobile>
    </x-ui.data-table>
@endsection

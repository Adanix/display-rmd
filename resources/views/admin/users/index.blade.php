@extends('layouts.admin')

@section('title', __('masjid.nav.users'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.users')"
        description="Kelola akun pengurus, bendahara, dan editor konten. Tidak ada pendaftaran publik; hanya Super Admin yang berwenang menetapkan peran."
    />

    <x-admin.form-section title="Tambah Pengguna Baru">
        <form method="POST" action="{{ route('admin.users.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @csrf
            <x-ui.input name="name" label="Nama Lengkap" required />
            <x-ui.input name="email" label="Alamat Email" type="email" required />
            <x-ui.input name="password" label="Kata Sandi Awal (Min 12 karakter)" type="password" required />
            <x-ui.select name="locale" label="Bahasa Dasbor" :options="['id' => 'Bahasa Indonesia', 'en' => 'English']" required />

            <fieldset class="md:col-span-2 space-y-2">
                <legend class="text-[15px] font-bold">Pilih Peran</legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach ($roles as $role)
                        <label class="flex items-start gap-2.5 p-3 rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-canvas)] cursor-pointer">
                            <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" class="w-5 h-5 mt-0.5 accent-[var(--color-brand-primary)]">
                            <span>
                                <strong class="block text-[15px]">{{ \Illuminate\Support\Facades\Lang::has('masjid.roles.'.$role->slug) ? __('masjid.roles.'.$role->slug) : $role->name }}</strong>
                                <span class="text-xs text-[var(--color-ink-muted)]">{{ \Illuminate\Support\Facades\Lang::has('masjid.role_descriptions.'.$role->slug) ? __('masjid.role_descriptions.'.$role->slug) : $role->description }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="md:col-span-2 flex justify-end">
                <x-ui.button type="submit" icon="plus">Buat Akun Pengguna</x-ui.button>
            </div>
        </form>
    </x-admin.form-section>

    <x-ui.data-table caption="Daftar pengguna masjid" :isEmpty="$users->isEmpty()">
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Pengguna</th>
                <th class="px-4 py-3">Peran</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Pengaturan</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($users as $member)
                <tr>
                    <td class="px-4 py-3">
                        <p class="font-bold">{{ $member->name }}</p>
                        <p class="text-sm text-[var(--color-ink-muted)]">{{ $member->email }}</p>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($member->roles as $r)
                                <x-ui.badge status="info" :label="\Illuminate\Support\Facades\Lang::has('masjid.roles.'.$r->slug) ? __('masjid.roles.'.$r->slug) : $r->name" />
                            @endforeach
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <x-ui.badge :status="$member->is_active ? 'active' : 'revoked'" :label="$member->is_active ? 'Aktif' : 'Nonaktif'" />
                    </td>
                    <td class="px-4 py-3">
                        @php $memberRoleIds = $member->roles->pluck('id')->all(); @endphp
                        <div class="flex flex-wrap items-center gap-2" x-data="confirmModal(false)">
                            <x-ui.button type="button" size="sm" variant="secondary" @click="show($event)">Ubah Pengguna</x-ui.button>
                            <x-ui.modal :name="'edit_user_'.$member->id" title="Ubah Akun & Peran Pengguna">
                                <form id="editUserForm_{{ $member->id }}" method="POST" action="{{ route('admin.users.update', $member) }}" class="space-y-4">
                                    @csrf
                                    @method('PUT')
                                    <x-ui.input :id="'edit_user_name_'.$member->id" name="name" label="Nama Lengkap" :value="$member->name" required />
                                    <fieldset class="space-y-2">
                                        <legend class="text-[15px] font-bold">Peran</legend>
                                        <div class="grid grid-cols-1 gap-2">
                                            @foreach ($roles as $role)
                                                <label class="flex items-start gap-2.5 p-2.5 rounded-[var(--radius-md)] border border-[var(--color-border-subtle)] bg-[var(--color-canvas)] cursor-pointer">
                                                    <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array($role->id, $memberRoleIds, true)) class="w-4 h-4 mt-0.5 accent-[var(--color-brand-primary)]">
                                                    <span class="text-sm font-bold">{{ \Illuminate\Support\Facades\Lang::has('masjid.roles.'.$role->slug) ? __('masjid.roles.'.$role->slug) : $role->name }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                    <label class="inline-flex items-center gap-2 text-sm font-bold cursor-pointer">
                                        <input type="hidden" name="is_active" value="0">
                                        <input type="checkbox" name="is_active" value="1" @checked($member->is_active) class="w-4 h-4 accent-[var(--color-brand-primary)]">
                                        <span>Akun Aktif</span>
                                    </label>
                                </form>
                                <x-slot:footer>
                                    <x-ui.button variant="secondary" @click="close()">Batal</x-ui.button>
                                    <x-ui.button type="submit" form="editUserForm_{{ $member->id }}">Simpan Perubahan</x-ui.button>
                                </x-slot:footer>
                            </x-ui.modal>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($users as $member)
                @php $memberRoleIds = $member->roles->pluck('id')->all(); @endphp
                <div class="admin-card space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-bold">{{ $member->name }}</p>
                        <x-ui.badge :status="$member->is_active ? 'active' : 'revoked'" :label="$member->is_active ? 'Aktif' : 'Nonaktif'" />
                    </div>
                    <p class="text-sm text-[var(--color-ink-muted)]">{{ $member->email }}</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($member->roles as $r)
                            <x-ui.badge status="info" :label="\Illuminate\Support\Facades\Lang::has('masjid.roles.'.$r->slug) ? __('masjid.roles.'.$r->slug) : $r->name" />
                        @endforeach
                    </div>
                    <form method="POST" action="{{ route('admin.users.update', $member) }}" class="flex flex-wrap items-center gap-2 pt-2 border-t border-[var(--color-border-subtle)]">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="name" value="{{ $member->name }}">
                        @foreach ($memberRoleIds as $mrId)
                            <input type="hidden" name="role_ids[]" value="{{ $mrId }}">
                        @endforeach
                        <label class="inline-flex items-center gap-1.5 text-sm font-bold">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked($member->is_active) class="w-4 h-4"> Aktif
                        </label>
                        <x-ui.button type="submit" size="sm" variant="secondary">Perbarui</x-ui.button>
                    </form>
                </div>
            @endforeach
        </x-slot:mobile>
    </x-ui.data-table>
@endsection

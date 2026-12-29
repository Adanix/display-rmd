@extends('layouts.admin')

@section('title', __('masjid.nav.prayer_schedule'))

@section('content')
    <x-admin.page-header
        :title="__('masjid.nav.prayer_schedule')"
        description="Tinjau jadwal sholat 14 hari mendatang dari KHGT Muhammadiyah atau lakukan koreksi manual yang tercatat audit."
    >
        <x-slot:actions>
            @if (auth()->user()->hasPermission('prayer.manage', $currentMosque->id))
                <x-ui.button variant="secondary" :href="route('admin.prayer.settings.edit')">Pengaturan Sholat</x-ui.button>
                <form method="POST" action="{{ route('admin.prayer.schedule.sync') }}">
                    @csrf
                    <x-ui.button type="submit" icon="refresh">{{ __('masjid.actions.sync_now') }} (KHGT)</x-ui.button>
                </form>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    @if ($rule === null || $rule->latitude === null || $rule->longitude === null)
        <x-ui.alert tone="warning" title="Koordinat Masjid Belum Dikonfirmasi">
            Tetapkan lintang, bujur, dan zona waktu masjid terlebih dahulu di
            <a href="{{ route('admin.prayer.settings.edit') }}" class="underline font-bold">Pengaturan Sholat</a>
            sebelum menjalankan sinkronisasi KHGT.
        </x-ui.alert>
    @endif

    @if ($lastSync || ($rule !== null && $rule->source !== 'manual'))
        <div class="admin-card flex flex-wrap items-center justify-between gap-3 text-[15px]">
            <div class="space-y-1">
                @if ($lastSync)
                    <div>
                        <span class="font-bold">Sinkronisasi Terakhir ({{ strtoupper($lastSync->provider) }}):</span>
                        {{ $lastSync->started_at->setTimezone($currentMosque->timezone)->format('d M Y H:i') }}
                    </div>
                @endif
                @if ($rule !== null && $rule->latitude !== null && $rule->longitude !== null)
                    <div class="text-sm text-[var(--color-ink-muted)]">
                        <span class="font-bold">Lokasi KHGT:</span>
                        {{ $rule->location_name ? $rule->location_name.' — ' : '' }}
                        {{ number_format((float) $rule->latitude, 5, '.', '') }}, {{ number_format((float) $rule->longitude, 5, '.', '') }}
                    </div>
                @endif
                @if ($rule !== null && $rule->source !== 'manual' && config('masjid.khgt.auto_sync_enabled', true))
                    <div class="text-sm text-[var(--color-brand-primary)] font-semibold">
                        Sinkronisasi harian otomatis API KHGT aktif (diperbarui otomatis 1× setiap hari setelah pukul 00:00).
                    </div>
                @endif
            </div>
            @if ($lastSync)
                <x-ui.badge :status="$lastSync->status === 'success' ? 'verified' : 'failed'" :label="$lastSync->status === 'success' ? 'Berhasil' : 'Gagal ('.$lastSync->error_code.')'" />
            @else
                <x-ui.badge status="info" label="Menunggu Sinkron Harian" />
            @endif
        </div>
    @endif

    <x-ui.data-table
        caption="Jadwal sholat harian masjid"
        :isEmpty="$schedules->isEmpty()"
        emptyTitle="Belum ada jadwal sholat terverifikasi"
        emptyDescription="Konfirmasi koordinat masjid di Pengaturan Sholat lalu klik Sinkronkan Sekarang."
    >
        <x-slot:head>
            <tr>
                <th class="px-3 py-3">Tanggal</th>
                <th class="px-3 py-3">Imsak</th>
                <th class="px-3 py-3">Subuh</th>
                <th class="px-3 py-3">Terbit</th>
                <th class="px-3 py-3">Dhuha</th>
                <th class="px-3 py-3">Dzuhur</th>
                <th class="px-3 py-3">Ashar</th>
                <th class="px-3 py-3">Maghrib</th>
                <th class="px-3 py-3">Isya</th>
                <th class="px-3 py-3">Status</th>
            </tr>
        </x-slot:head>
        <x-slot:rows>
            @foreach ($schedules as $row)
                <tr @class(['bg-[var(--color-surface-subtle)]/50' => $row->local_date->format('Y-m-d') === $todayLocal])>
                    <td class="px-3 py-3 font-bold whitespace-nowrap">{{ $row->local_date->translatedFormat('D, d M Y') }}</td>
                    <td class="px-3 py-3 tabular-nums">{{ $row->imsak_time }}</td>
                    <td class="px-3 py-3 tabular-nums font-bold">{{ $row->subuh_time }}</td>
                    <td class="px-3 py-3 tabular-nums">{{ $row->syuruq_time }}</td>
                    <td class="px-3 py-3 tabular-nums">{{ $row->dhuha_time }}</td>
                    <td class="px-3 py-3 tabular-nums font-bold">{{ $row->dzuhur_time }}</td>
                    <td class="px-3 py-3 tabular-nums font-bold">{{ $row->ashar_time }}</td>
                    <td class="px-3 py-3 tabular-nums font-bold">{{ $row->maghrib_time }}</td>
                    <td class="px-3 py-3 tabular-nums font-bold">{{ $row->isya_time }}</td>
                    <td class="px-3 py-3">
                        <x-ui.badge :status="$row->is_manual_override ? 'manual_override' : $row->verification_status" />
                    </td>
                </tr>
            @endforeach
        </x-slot:rows>
        <x-slot:mobile>
            @foreach ($schedules as $row)
                <div class="admin-card space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold">{{ $row->local_date->translatedFormat('l, d M Y') }}</span>
                        <x-ui.badge :status="$row->is_manual_override ? 'manual_override' : $row->verification_status" />
                    </div>
                    <dl class="grid grid-cols-4 gap-2 text-sm tabular-nums">
                        <div><dt class="text-[var(--color-ink-muted)]">Imsak</dt><dd class="font-bold">{{ $row->imsak_time }}</dd></div>
                        <div><dt class="text-[var(--color-ink-muted)]">Subuh</dt><dd class="font-bold">{{ $row->subuh_time }}</dd></div>
                        <div><dt class="text-[var(--color-ink-muted)]">Terbit</dt><dd class="font-bold">{{ $row->syuruq_time }}</dd></div>
                        <div><dt class="text-[var(--color-ink-muted)]">Dhuha</dt><dd class="font-bold">{{ $row->dhuha_time }}</dd></div>
                        <div><dt class="text-[var(--color-ink-muted)]">Dzuhur</dt><dd class="font-bold">{{ $row->dzuhur_time }}</dd></div>
                        <div><dt class="text-[var(--color-ink-muted)]">Ashar</dt><dd class="font-bold">{{ $row->ashar_time }}</dd></div>
                        <div><dt class="text-[var(--color-ink-muted)]">Maghrib</dt><dd class="font-bold">{{ $row->maghrib_time }}</dd></div>
                        <div><dt class="text-[var(--color-ink-muted)]">Isya</dt><dd class="font-bold">{{ $row->isya_time }}</dd></div>
                    </dl>
                </div>
            @endforeach
        </x-slot:mobile>
        <x-slot:pagination>{{ $schedules->links() }}</x-slot:pagination>
    </x-ui.data-table>

    @if (auth()->user()->hasPermission('prayer.override', $currentMosque->id))
        <x-admin.form-section title="Koreksi Manual Tanggal Tertentu" description="Koreksi manual tidak menghapus data sumber KHGT dan wajib mencantumkan alasan yang diaudit.">
            <form
                x-data="{ overrideDate: '{{ $todayLocal }}' }"
                method="POST"
                :action="`{{ url('/admin/prayer/schedule') }}/${overrideDate}/override`"
                class="space-y-4"
            >
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="override_date_input" class="text-[15px] font-bold">Tanggal (Lokal)</label>
                        <input id="override_date_input" type="date" x-model="overrideDate" required class="min-h-12 px-3.5 border border-[var(--color-border-strong)] rounded-[var(--radius-md)] bg-[var(--color-surface)]">
                    </div>
                    <x-ui.input name="reason" label="Alasan Koreksi Manual (min 10 karakter)" required wrapper-class="sm:col-span-2" />
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach (['imsak' => '04:00', 'subuh' => '04:10', 'syuruq' => '05:25', 'dhuha' => '05:45', 'dzuhur' => '11:40', 'ashar' => '15:05', 'maghrib' => '17:55', 'isya' => '19:10'] as $field => $def)
                        <x-ui.input :name="$field" :label="__('masjid.prayers.'.$field)" type="time" :value="$def" required />
                    @endforeach
                </div>

                <div class="flex justify-end">
                    <x-ui.button type="submit">Simpan Koreksi Manual</x-ui.button>
                </div>
            </form>
        </x-admin.form-section>
    @endif
@endsection

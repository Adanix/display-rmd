<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mosque;
use App\Models\TvDevice;
use App\Models\TvPairingCode;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Tv\TvDeviceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function __construct(
        private readonly TvDeviceService $deviceService,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $devices = TvDevice::query()
            ->forMosque($mosque->id)
            ->orderByDesc('last_seen_at')
            ->orderBy('name')
            ->get();

        $activeCodes = TvPairingCode::query()
            ->where('mosque_id', $mosque->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now()->utc())
            ->orderByDesc('created_at')
            ->get();

        return view('admin.devices.index', [
            'devices' => $devices,
            'activeCodes' => $activeCodes,
        ]);
    }

    public function createPairingCode(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('device.manage', $mosque->id) || $user->hasPermission('device.pair', $mosque->id), 403);

        $validated = $request->validate([
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $generated = $this->deviceService->generatePairingCode($mosque, $validated['device_name'] ?? null, $user);

        return back()
            ->with('status', 'Kode pemasangan 8 digit dibuat dan berlaku selama 5 menit (sekali pakai).')
            ->with('generated_pairing_code', $generated['code']);
    }

    public function update(Request $request, TvDevice $device): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($device->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('device.manage', $mosque->id), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'location_label' => ['nullable', 'string', 'max:120'],
        ]);

        $before = $device->only(['name', 'location_label']);
        $device->update($validated);
        $this->audit->record('tv.device_renamed', $mosque->id, $user, target: $device, before: $before, after: $validated);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function revoke(Request $request, TvDevice $device): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($device->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('device.manage', $mosque->id), 403);

        $this->deviceService->revokeDevice($device, $user);

        return back()->with('status', 'Akses perangkat TV telah dicabut.');
    }
}

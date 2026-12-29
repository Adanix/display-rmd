<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Prayer\KhgtApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PrayerSettingsController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly KhgtApiClient $khgtClient,
    ) {}

    public function edit(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $rule = PrayerRule::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            array_merge(PrayerRule::defaultAttributes(), [
                'timezone' => $mosque->timezone,
                'latitude' => $mosque->latitude ?? config('masjid.khgt.default_latitude'),
                'longitude' => $mosque->longitude ?? config('masjid.khgt.default_longitude'),
            ])
        );

        if ($rule->latitude === null) {
            $rule->latitude = $mosque->latitude ?? config('masjid.khgt.default_latitude');
        }
        if ($rule->longitude === null) {
            $rule->longitude = $mosque->longitude ?? config('masjid.khgt.default_longitude');
        }
        if ($rule->location_name === null) {
            $rule->location_name = config('masjid.khgt.default_location_name');
        }

        return view('admin.prayer.settings', ['rule' => $rule]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'source' => ['required', 'in:khgt,manual'],
            'location_name' => ['nullable', 'string', 'max:160'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'timezone' => ['required', 'timezone'],
            'hijri_rollover_policy' => ['required', 'in:civil_midnight,after_maghrib'],
            'adhan_fallback_minutes' => ['required', 'integer', 'between:2,8'],
            'imsak_offset_minutes' => ['required', 'integer', 'between:1,30'],
            'dhuha_offset_minutes' => ['required', 'integer', 'between:5,45'],
            'friday_suppression_start' => ['required', 'date_format:H:i'],
            'friday_suppression_end' => ['required', 'date_format:H:i', 'after:friday_suppression_start'],
            'pre_adhan_minutes' => ['required', 'array', 'max:5'],
            'pre_adhan_minutes.subuh' => ['required', 'integer', 'between:0,30'],
            'pre_adhan_minutes.dzuhur' => ['required', 'integer', 'between:0,30'],
            'pre_adhan_minutes.ashar' => ['required', 'integer', 'between:0,30'],
            'pre_adhan_minutes.maghrib' => ['required', 'integer', 'between:0,30'],
            'pre_adhan_minutes.isya' => ['required', 'integer', 'between:0,30'],
            'iqamah_minutes' => ['required', 'array', 'max:5'],
            'iqamah_minutes.subuh' => ['required', 'integer', 'between:0,45'],
            'iqamah_minutes.dzuhur' => ['required', 'integer', 'between:0,45'],
            'iqamah_minutes.ashar' => ['required', 'integer', 'between:0,45'],
            'iqamah_minutes.maghrib' => ['required', 'integer', 'between:0,45'],
            'iqamah_minutes.isya' => ['required', 'integer', 'between:0,45'],
            'dim_minutes' => ['required', 'array', 'max:6'],
            'dim_minutes.subuh' => ['required', 'integer', 'between:5,45'],
            'dim_minutes.dzuhur' => ['required', 'integer', 'between:5,45'],
            'dim_minutes.ashar' => ['required', 'integer', 'between:5,45'],
            'dim_minutes.maghrib' => ['required', 'integer', 'between:5,45'],
            'dim_minutes.isya' => ['required', 'integer', 'between:5,45'],
            'dim_minutes.jumuah' => ['required', 'integer', 'between:5,60'],
            'correction_minutes' => ['nullable', 'array', 'max:8'],
            'correction_minutes.imsak' => ['nullable', 'integer', 'between:-15,15'],
            'correction_minutes.subuh' => ['nullable', 'integer', 'between:-15,15'],
            'correction_minutes.syuruq' => ['nullable', 'integer', 'between:-15,15'],
            'correction_minutes.dhuha' => ['nullable', 'integer', 'between:-15,15'],
            'correction_minutes.dzuhur' => ['nullable', 'integer', 'between:-15,15'],
            'correction_minutes.ashar' => ['nullable', 'integer', 'between:-15,15'],
            'correction_minutes.maghrib' => ['nullable', 'integer', 'between:-15,15'],
            'correction_minutes.isya' => ['nullable', 'integer', 'between:-15,15'],
            'derive_imsak_fallback' => ['nullable', 'boolean'],
            'derive_dhuha_fallback' => ['nullable', 'boolean'],
            'show_dim_clock' => ['nullable', 'boolean'],
            'tarhim_enabled' => ['nullable', 'boolean'],
            'adhan_enabled' => ['nullable', 'boolean'],
            'fallback_beep' => ['nullable', 'boolean'],
        ]);

        $rule = PrayerRule::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            PrayerRule::defaultAttributes()
        );

        $before = $rule->toArray();
        $obligatoryKeys = ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'];
        $dimKeys = ['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya', 'jumuah'];
        $correctionKeys = ['imsak', 'subuh', 'syuruq', 'dhuha', 'dzuhur', 'ashar', 'maghrib', 'isya'];

        $preAdhanClean = [];
        $iqamahClean = [];
        foreach ($obligatoryKeys as $k) {
            $preAdhanClean[$k] = (int) $validated['pre_adhan_minutes'][$k];
            $iqamahClean[$k] = (int) $validated['iqamah_minutes'][$k];
        }

        $dimClean = [];
        foreach ($dimKeys as $k) {
            $dimClean[$k] = (int) $validated['dim_minutes'][$k];
        }

        $correctionClean = [];
        foreach ($correctionKeys as $k) {
            if (isset($validated['correction_minutes'][$k]) && $validated['correction_minutes'][$k] !== '') {
                $correctionClean[$k] = (int) $validated['correction_minutes'][$k];
            }
        }

        $existingAudio = is_array($rule->enabled_audio) ? $rule->enabled_audio : [];

        $rule->update([
            'source' => $validated['source'],
            'location_name' => $validated['location_name'] ?? null,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'timezone' => $validated['timezone'],
            'hijri_rollover_policy' => $validated['hijri_rollover_policy'],
            'adhan_fallback_minutes' => (int) $validated['adhan_fallback_minutes'],
            'imsak_offset_minutes' => (int) $validated['imsak_offset_minutes'],
            'dhuha_offset_minutes' => (int) $validated['dhuha_offset_minutes'],
            'friday_suppression_start' => $validated['friday_suppression_start'],
            'friday_suppression_end' => $validated['friday_suppression_end'],
            'pre_adhan_minutes' => $preAdhanClean,
            'iqamah_minutes' => $iqamahClean,
            'dim_minutes' => $dimClean,
            'correction_minutes' => $correctionClean,
            'derive_imsak_fallback' => $request->boolean('derive_imsak_fallback'),
            'derive_dhuha_fallback' => $request->boolean('derive_dhuha_fallback'),
            'show_dim_clock' => $request->boolean('show_dim_clock'),
            'enabled_audio' => [
                'tarhim_enabled' => $request->has('tarhim_enabled') ? $request->boolean('tarhim_enabled') : (bool) ($existingAudio['tarhim_enabled'] ?? false),
                'adhan_enabled' => $request->boolean('adhan_enabled'),
                'fallback_beep' => $request->has('fallback_beep') ? $request->boolean('fallback_beep') : (bool) ($existingAudio['fallback_beep'] ?? true),
            ],
            'updated_by' => $user->id,
        ]);

        $mosque->update([
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'timezone' => $validated['timezone'],
            'calendar_policy' => $validated['source'],
        ]);

        $this->audit->record('prayer.settings_updated', $mosque->id, $user, target: $rule, before: $before, after: $rule->fresh()->toArray());
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function searchLocation(Request $request): JsonResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']]);

        try {
            $result = $this->khgtClient->searchLocation($mosque, $validated['q']);

            return response()->json($result);
        } catch (Throwable) {
            return response()->json(['success' => false, 'message' => 'Layanan pencarian lokasi KHGT sedang tidak tersedia.'], 502);
        }
    }
}

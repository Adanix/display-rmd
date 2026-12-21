<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function edit(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $phbiEvents = PhbiEvent::query()->forMosque($mosque->id)->orderBy('event_date')->get();

        return view('admin.settings', [
            'mosque' => $mosque,
            'phbiEvents' => $phbiEvents,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'timezone' => ['required', 'timezone'],
            'default_language' => ['required', 'in:id,en'],
            'display_language' => ['required', 'in:id,en'],
            'calendar_policy' => ['required', 'in:khgt,manual'],
        ]);

        $before = $mosque->only(['timezone', 'default_language', 'display_language', 'calendar_policy']);
        $mosque->update($validated);

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1, 'updated_by' => $user->id]
        );
        $mergedSettings = array_merge(DisplaySetting::defaultSettings(), $setting->settings ?? [], [
            'display_language' => $validated['display_language'],
        ]);
        $setting->update([
            'settings' => $mergedSettings,
            'version' => $setting->version + 1,
            'updated_by' => $user->id,
        ]);

        $this->audit->record('system.settings_updated', $mosque->id, $user, target: $mosque, before: $before, after: $validated);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function storePhbi(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'event_date' => ['required', 'date'],
            'hijri_reference' => ['nullable', 'string', 'max:80'],
            'source' => ['required', 'in:khgt,manual'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'countdown_enabled' => ['nullable', 'boolean'],
        ]);

        $phbi = PhbiEvent::query()->create([
            'mosque_id' => $mosque->id,
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(4)),
            'event_date' => $validated['event_date'],
            'hijri_reference' => $validated['hijri_reference'] ?? null,
            'source' => $validated['source'],
            'override_reason' => $validated['override_reason'] ?? null,
            'countdown_enabled' => $request->boolean('countdown_enabled', true),
            'status' => 'published',
            'updated_by' => $user->id,
        ]);

        $this->audit->record('phbi.created', $mosque->id, $user, target: $phbi, after: $phbi->only(['name', 'event_date', 'source']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function destroyPhbi(Request $request, PhbiEvent $phbiEvent): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($phbiEvent->mosque_id === $mosque->id, 404);

        $phbiEvent->delete();
        $this->audit->record('phbi.deleted', $mosque->id, $user, target: PhbiEvent::class, targetId: $phbiEvent->id);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }
}

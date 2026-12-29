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

class PhbiEventController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $phbiEvents = PhbiEvent::query()
            ->forMosque($mosque->id)
            ->orderBy('event_date')
            ->get();

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1]
        );
        $normalized = DisplaySetting::normalizeSettings($setting->settings ?? []);

        return view('admin.phbi-events.index', [
            'phbiEvents' => $phbiEvents,
            'phbiSlideEnabled' => (bool) ($normalized['enabled_slide_types']['phbi_countdown'] ?? true),
            'disabledSlideKeys' => $normalized['disabled_slide_keys'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'hijri_reference' => ['nullable', 'string', 'max:80'],
            'source' => ['required', 'in:khgt,manual'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'countdown_enabled' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:draft,published'],
        ]);

        $slugBase = Str::slug($validated['name']) ?: 'phbi';
        do {
            $slug = Str::limit($slugBase, 150, '').'-'.Str::lower(Str::random(6));
        } while (PhbiEvent::query()->forMosque($mosque->id)->where('slug', $slug)->exists());

        $phbi = PhbiEvent::query()->create([
            'mosque_id' => $mosque->id,
            'name' => trim($validated['name']),
            'slug' => $slug,
            'event_date' => $validated['event_date'],
            'hijri_reference' => isset($validated['hijri_reference']) && trim((string) $validated['hijri_reference']) !== '' ? trim((string) $validated['hijri_reference']) : null,
            'source' => $validated['source'],
            'override_reason' => isset($validated['override_reason']) && trim((string) $validated['override_reason']) !== '' ? trim((string) $validated['override_reason']) : null,
            'countdown_enabled' => $request->has('countdown_enabled') ? $request->boolean('countdown_enabled') : true,
            'status' => $validated['status'] ?? 'published',
            'updated_by' => $user->id,
        ]);

        $this->audit->record('phbi.created', $mosque->id, $user, target: $phbi, after: $phbi->only(['name', 'event_date', 'source', 'countdown_enabled', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function update(Request $request, PhbiEvent $phbiEvent): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($phbiEvent->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'event_date' => ['required', 'date'],
            'hijri_reference' => ['nullable', 'string', 'max:80'],
            'source' => ['required', 'in:khgt,manual'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'countdown_enabled' => ['nullable', 'boolean'],
            'status' => ['required', 'in:draft,published'],
        ]);

        $before = $phbiEvent->only(['name', 'event_date', 'hijri_reference', 'source', 'countdown_enabled', 'status']);

        $phbiEvent->update([
            'name' => trim($validated['name']),
            'event_date' => $validated['event_date'],
            'hijri_reference' => isset($validated['hijri_reference']) && trim((string) $validated['hijri_reference']) !== '' ? trim((string) $validated['hijri_reference']) : null,
            'source' => $validated['source'],
            'override_reason' => isset($validated['override_reason']) && trim((string) $validated['override_reason']) !== '' ? trim((string) $validated['override_reason']) : null,
            'countdown_enabled' => $request->boolean('countdown_enabled'),
            'status' => $validated['status'],
            'updated_by' => $user->id,
        ]);

        $this->audit->record('phbi.updated', $mosque->id, $user, target: $phbiEvent, before: $before, after: $phbiEvent->only(['name', 'event_date', 'hijri_reference', 'source', 'countdown_enabled', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function toggle(Request $request, PhbiEvent $phbiEvent): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($phbiEvent->mosque_id === $mosque->id, 404);

        $nextEnabled = ! ($phbiEvent->countdown_enabled && $phbiEvent->status === 'published');

        $phbiEvent->update([
            'countdown_enabled' => $nextEnabled,
            'status' => $nextEnabled ? 'published' : $phbiEvent->status,
            'updated_by' => $user->id,
        ]);

        if ($nextEnabled) {
            $key = 'phbi:'.$phbiEvent->id;
            DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($key): array {
                $current['disabled_slide_keys'] = array_values(array_filter(
                    $current['disabled_slide_keys'],
                    static fn (string $k): bool => $k !== $key
                ));

                return $current;
            });
        }

        $this->audit->record('phbi.toggled', $mosque->id, $user, target: $phbiEvent, after: ['countdown_enabled' => $nextEnabled]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', $nextEnabled ? 'Slide Hari Besar Islam diaktifkan.' : 'Slide Hari Besar Islam disembunyikan.');
    }

    public function destroy(Request $request, PhbiEvent $phbiEvent): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($phbiEvent->mosque_id === $mosque->id, 404);

        $before = $phbiEvent->only(['name', 'event_date']);
        $id = $phbiEvent->id;
        $phbiEvent->delete();

        $this->audit->record('phbi.deleted', $mosque->id, $user, target: PhbiEvent::class, targetId: $id, before: $before);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }
}

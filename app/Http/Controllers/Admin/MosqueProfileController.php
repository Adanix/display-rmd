<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DisplaySetting;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Media\MediaProcessingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MosqueProfileController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly MediaProcessingService $mediaService,
    ) {}

    public function edit(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        Gate::authorize('view', $mosque);
        $logos = MediaAsset::query()
            ->forMosque($mosque->id)
            ->where('status', 'approved')
            ->whereIn('kind', ['logo', 'image'])
            ->orderByDesc('created_at')
            ->get();

        return view('admin.mosque-profile', [
            'mosque' => $mosque,
            'logos' => $logos,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('update', $mosque);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'short_address' => ['required', 'string', 'max:240'],
            'full_address' => ['nullable', 'string', 'max:1000'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'show_contact_on_tv' => ['nullable', 'boolean'],
            'logo_media_id' => [
                'nullable',
                Rule::exists('media_assets', 'id')
                    ->where('mosque_id', $mosque->id)
                    ->where('status', 'approved')
                    ->whereIn('kind', ['logo', 'image'])
                    ->whereNull('deleted_at'),
            ],
            'timezone' => ['required', 'timezone'],
            'default_language' => ['required', 'in:id,en'],
            'display_language' => ['required', 'in:id,en'],
        ]);

        $before = $mosque->only(['name', 'short_address', 'full_address', 'contact_phone', 'show_contact_on_tv', 'logo_media_id', 'timezone', 'default_language', 'display_language']);

        $mosque->update([
            'name' => trim($validated['name']),
            'short_address' => trim($validated['short_address']),
            'full_address' => isset($validated['full_address']) ? trim((string) $validated['full_address']) : null,
            'contact_phone' => isset($validated['contact_phone']) ? trim((string) $validated['contact_phone']) : null,
            'show_contact_on_tv' => $request->boolean('show_contact_on_tv'),
            'logo_media_id' => $validated['logo_media_id'] ?? null,
            'timezone' => $validated['timezone'],
            'default_language' => $validated['default_language'],
            'display_language' => $validated['display_language'],
        ]);

        PrayerRule::query()->where('mosque_id', $mosque->id)->update([
            'timezone' => $validated['timezone'],
            'updated_by' => $user->id,
        ]);

        DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($validated): array {
            $current['display_language'] = $validated['display_language'];

            return $current;
        });

        Cache::forget('mdis_default_mosque_locale');

        $this->mediaService->syncUsage($mosque->logo_media_id, Mosque::class, $mosque->id, 'logo');
        $this->audit->record('mosque.profile_updated', $mosque->id, $user, target: $mosque, before: $before, after: $mosque->only(['name', 'short_address', 'full_address', 'contact_phone', 'show_contact_on_tv', 'logo_media_id', 'timezone', 'default_language', 'display_language']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }
}

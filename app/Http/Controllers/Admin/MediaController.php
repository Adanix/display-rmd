<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DisplaySetting;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Media\MediaProcessingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class MediaController extends Controller
{
    public function __construct(
        private readonly MediaProcessingService $mediaService,
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $kind = (string) $request->query('kind', '');

        $assets = MediaAsset::query()
            ->forMosque($mosque->id)
            ->withCount('usages')
            ->when($kind !== '', fn ($q) => $q->where('kind', $kind))
            ->orderByDesc('created_at')
            ->paginate(24)
            ->withQueryString();

        return view('admin.media.index', ['assets' => $assets]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'kind' => ['required', 'in:image,video,logo,qris,receipt'],
            'crop_mode' => ['required', 'in:contain,cover,original'],
            'show_in_gallery' => ['nullable', 'boolean'],
            'file' => ['required', 'file', 'max:102400'],
        ]);

        try {
            $this->mediaService->upload(
                mosque: $mosque,
                file: $request->file('file'),
                title: $validated['title'],
                kind: $validated['kind'],
                actor: $user,
                cropMode: $validated['crop_mode'],
                showInGallery: in_array($validated['kind'], ['image', 'video'], true) && $request->boolean('show_in_gallery'),
            );

            $this->snapshotService->publish($mosque, $user);

            return back()->with('status', __('masjid.messages.saved'));
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }
    }

    public function approve(Request $request, MediaAsset $medium): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($medium->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('media.approve', $mosque->id), 403);

        $medium->update([
            'status' => 'approved',
            'approved_by' => $user->id,
        ]);

        $this->audit->record('media.approved', $mosque->id, $user, target: $medium);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function update(Request $request, MediaAsset $medium): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($medium->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'crop_mode' => ['required', 'in:contain,cover,original'],
            'show_in_gallery' => ['nullable', 'boolean'],
        ]);

        $showInGallery = in_array($medium->kind, ['image', 'video'], true) && $request->boolean('show_in_gallery');

        $medium->update([
            'title' => isset($validated['title']) && trim((string) $validated['title']) !== '' ? trim((string) $validated['title']) : $medium->title,
            'crop_mode' => $validated['crop_mode'],
            'show_in_gallery' => $showInGallery,
        ]);

        if ($showInGallery) {
            $this->ensureGallerySlideVisible($mosque, $medium, $user);
        }

        $this->audit->record('media.updated', $mosque->id, $user, target: $medium, after: $medium->only(['title', 'crop_mode', 'show_in_gallery']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function toggleGallery(Request $request, MediaAsset $medium): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($medium->mosque_id === $mosque->id, 404);

        if (! in_array($medium->kind, ['image', 'video'], true)) {
            return back()->with('error', 'Hanya poster/gambar atau video yang dapat ditampilkan sebagai Slide Poster 16:9.');
        }

        $nextState = ! $medium->show_in_gallery;
        $medium->update(['show_in_gallery' => $nextState]);

        if ($nextState) {
            $this->ensureGallerySlideVisible($mosque, $medium, $user);
        }

        $this->audit->record('media.gallery_toggled', $mosque->id, $user, target: $medium, after: ['show_in_gallery' => $nextState]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', $nextState ? 'Poster ditampilkan pada Slide Poster 16:9 TV.' : 'Poster disembunyikan dari Slide Poster 16:9 TV.');
    }

    private function ensureGallerySlideVisible(Mosque $mosque, MediaAsset $medium, User $user): void
    {
        $setting = DisplaySetting::query()->where('mosque_id', $mosque->id)->first();
        if ($setting === null) {
            return;
        }

        $current = DisplaySetting::normalizeSettings($setting->settings ?? []);
        $key = 'gallery:'.$medium->id;
        $nextDisabled = array_values(array_filter(
            $current['disabled_slide_keys'],
            static fn (string $k): bool => $k !== $key
        ));

        if ($nextDisabled !== $current['disabled_slide_keys']) {
            $current['disabled_slide_keys'] = $nextDisabled;
            $setting->update([
                'settings' => $current,
                'version' => $setting->version + 1,
                'updated_by' => $user->id,
            ]);
        }
    }

    public function destroy(Request $request, MediaAsset $medium): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($medium->mosque_id === $mosque->id, 404);

        try {
            $this->mediaService->deleteIfUnused($medium, $user);
            $this->snapshotService->publish($mosque, $user);

            return back()->with('status', __('masjid.messages.saved'));
        } catch (ConflictHttpException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}

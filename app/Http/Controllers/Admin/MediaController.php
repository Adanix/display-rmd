<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
            'kind' => ['required', 'in:image,video,logo,receipt'],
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
                showInGallery: $validated['kind'] !== 'receipt' && $request->boolean('show_in_gallery'),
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
            'crop_mode' => ['required', 'in:contain,cover,original'],
            'show_in_gallery' => ['nullable', 'boolean'],
        ]);

        $medium->update([
            'crop_mode' => $validated['crop_mode'],
            'show_in_gallery' => $medium->kind !== 'receipt' && $request->boolean('show_in_gallery'),
        ]);

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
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

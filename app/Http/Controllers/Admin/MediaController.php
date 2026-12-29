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
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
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
        /** @var User $user */
        $user = $request->user();
        $kind = (string) $request->query('kind', '');
        $allowedKinds = $this->allowedKindsFor($user, $mosque);

        $assets = MediaAsset::query()
            ->forMosque($mosque->id)
            ->whereIn('kind', $allowedKinds)
            ->withCount('usages')
            ->when($kind !== '' && in_array($kind, $allowedKinds, true), fn ($q) => $q->where('kind', $kind))
            ->orderByDesc('created_at')
            ->paginate(24)
            ->withQueryString();

        return view('admin.media.index', [
            'assets' => $assets,
            'allowedKinds' => $allowedKinds,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        $allowedKinds = $this->allowedKindsFor($user, $mosque);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in($allowedKinds)],
            'crop_mode' => ['required', 'in:contain,cover,original'],
            'show_in_gallery' => ['nullable', 'boolean'],
            'file' => ['required', 'file', 'max:102400'],
        ]);

        try {
            $canPublishToGallery = $user->hasPermission('media.approve', $mosque->id)
                || $user->hasPermission('display.manage', $mosque->id);

            $asset = $this->mediaService->upload(
                mosque: $mosque,
                file: $request->file('file'),
                title: $validated['title'],
                kind: $validated['kind'],
                actor: $user,
                cropMode: $validated['crop_mode'],
                showInGallery: $canPublishToGallery
                    && in_array($validated['kind'], ['image', 'video'], true)
                    && $request->boolean('show_in_gallery'),
            );

            if ($asset->status === 'approved' && $asset->kind !== 'receipt') {
                $this->snapshotService->publish($mosque, $user);
            }

            return back()->with('status', __('masjid.messages.saved'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['file' => __('masjid.messages.upload_failed')]);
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
        $this->assertCanManageKind($user, $mosque, $medium->kind);

        if ($medium->status === 'approved') {
            return back()->with('status', __('masjid.messages.saved'));
        }

        $medium->update([
            'status' => 'approved',
            'approved_by' => $user->id,
        ]);

        $this->audit->record('media.approved', $mosque->id, $user, target: $medium);
        if ($medium->kind !== 'receipt') {
            $this->snapshotService->publish($mosque, $user);
        }

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function update(Request $request, MediaAsset $medium): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($medium->mosque_id === $mosque->id, 404);
        $this->assertCanManageKind($user, $mosque, $medium->kind);

        $canApproveOrDisplay = $user->hasPermission('media.approve', $mosque->id)
            || $user->hasPermission('display.manage', $mosque->id);

        if ($medium->kind !== 'receipt' && $medium->status === 'approved' && ! $canApproveOrDisplay) {
            abort(403, __('masjid.messages.permission_denied'));
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'crop_mode' => ['required', 'in:contain,cover,original'],
            'show_in_gallery' => ['nullable', 'boolean'],
        ]);

        $showInGallery = $canApproveOrDisplay && in_array($medium->kind, ['image', 'video'], true)
            ? $request->boolean('show_in_gallery')
            : $medium->show_in_gallery;

        $medium->update([
            'title' => isset($validated['title']) && trim((string) $validated['title']) !== '' ? trim((string) $validated['title']) : $medium->title,
            'crop_mode' => $validated['crop_mode'],
            'show_in_gallery' => $showInGallery,
        ]);

        if ($showInGallery && $medium->kind !== 'receipt') {
            $this->ensureGallerySlideVisible($mosque, $medium, $user);
        }

        $this->audit->record('media.updated', $mosque->id, $user, target: $medium, after: $medium->only(['title', 'crop_mode', 'show_in_gallery']));
        if ($medium->status === 'approved' && $medium->kind !== 'receipt') {
            $this->snapshotService->publish($mosque, $user);
        }

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function toggleGallery(Request $request, MediaAsset $medium): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($medium->mosque_id === $mosque->id, 404);
        $this->assertCanManageKind($user, $mosque, $medium->kind);

        $canPublishToGallery = $user->hasPermission('media.approve', $mosque->id)
            || $user->hasPermission('display.manage', $mosque->id);
        abort_unless($canPublishToGallery, 403, __('masjid.messages.permission_denied'));

        if (! in_array($medium->kind, ['image', 'video'], true)) {
            return back()->with('error', 'Hanya poster/gambar atau video yang dapat ditampilkan sebagai Slide Poster 3:4.');
        }

        $nextState = ! $medium->show_in_gallery;
        $medium->update(['show_in_gallery' => $nextState]);

        if ($nextState) {
            $this->ensureGallerySlideVisible($mosque, $medium, $user);
        }

        $this->audit->record('media.gallery_toggled', $mosque->id, $user, target: $medium, after: ['show_in_gallery' => $nextState]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', $nextState ? 'Poster ditampilkan pada Slide Poster 3:4 TV.' : 'Poster disembunyikan dari Slide Poster 3:4 TV.');
    }

    private function ensureGallerySlideVisible(Mosque $mosque, MediaAsset $medium, User $user): void
    {
        $key = 'gallery:'.$medium->id;

        DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($key): array {
            $current['disabled_slide_keys'] = array_values(array_filter(
                $current['disabled_slide_keys'],
                static fn (string $k): bool => $k !== $key
            ));

            return $current;
        });
    }

    public function destroy(Request $request, MediaAsset $medium): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($medium->mosque_id === $mosque->id, 404);
        $this->assertCanManageKind($user, $mosque, $medium->kind);

        $canApproveOrDisplay = $user->hasPermission('media.approve', $mosque->id)
            || $user->hasPermission('display.manage', $mosque->id);
        if ($medium->kind !== 'receipt' && $medium->status === 'approved' && ! $canApproveOrDisplay) {
            abort(403, __('masjid.messages.permission_denied'));
        }

        try {
            $wasPublicApproved = $medium->kind !== 'receipt' && $medium->status === 'approved';
            $this->mediaService->deleteIfUnused($medium, $user);

            if ($wasPublicApproved) {
                $this->snapshotService->publish($mosque, $user);
            }

            return back()->with('status', __('masjid.messages.saved'));
        } catch (ConflictHttpException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Determine which media kinds the user is authorized to view and manage.
     *
     * @return list<string>
     */
    private function allowedKindsFor(User $user, Mosque $mosque): array
    {
        if ($user->isSuperAdmin($mosque->id)) {
            return ['image', 'video', 'logo', 'receipt'];
        }

        $canFinance = $user->hasPermission('finance.manage', $mosque->id);
        $canContent = $user->hasPermission('content.manage', $mosque->id)
            || $user->hasPermission('content.draft', $mosque->id)
            || $user->hasPermission('display.manage', $mosque->id)
            || $user->hasPermission('media.approve', $mosque->id);

        $kinds = [];
        if ($canContent) {
            $kinds = ['image', 'video', 'logo'];
        }
        if ($canFinance) {
            $kinds[] = 'receipt';
        }

        return $kinds !== [] ? $kinds : ['image', 'video', 'logo'];
    }

    private function assertCanManageKind(User $user, Mosque $mosque, string $kind): void
    {
        abort_unless(
            in_array($kind, $this->allowedKindsFor($user, $mosque), true),
            403,
            __('masjid.messages.permission_denied')
        );
    }
}

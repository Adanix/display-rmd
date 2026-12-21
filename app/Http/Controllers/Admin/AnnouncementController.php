<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AnnouncementCategory;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\NoticeSeverity;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\ContentItem;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Media\MediaProcessingService;
use App\Support\HtmlSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly MediaProcessingService $mediaService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $category = (string) $request->query('category', '');
        $search = trim((string) $request->query('q', ''));

        $announcements = Announcement::query()
            ->forMosque($mosque->id)
            ->with(['contentItem', 'poster'])
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($search !== '', fn ($q) => $q->whereHas('contentItem', fn ($ci) => $ci->where('title', 'like', "%{$search}%")))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.announcements.index', [
            'announcements' => $announcements,
            'categories' => AnnouncementCategory::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $media = MediaAsset::query()->forMosque($mosque->id)->where('status', 'approved')->where('kind', 'image')->orderByDesc('created_at')->get();

        return view('admin.announcements.form', [
            'announcement' => new Announcement,
            'contentItem' => new ContentItem(['status' => ContentStatus::Draft]),
            'categories' => AnnouncementCategory::cases(),
            'severities' => [NoticeSeverity::Standard, NoticeSeverity::Urgent],
            'statuses' => ContentStatus::cases(),
            'mediaAssets' => $media,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateAnnouncement($request, $mosque);
        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $category = AnnouncementCategory::from($validated['category']);
        $startsAt = CarbonImmutable::parse($validated['starts_at'], $tz)->utc();
        $endsAt = CarbonImmutable::parse($validated['ends_at'], $tz)->utc();

        $maxHours = $category->defaultMaxHours();
        if ($startsAt->diffInHours($endsAt) > $maxHours && trim((string) ($validated['extension_reason'] ?? '')) === '') {
            return back()->withInput()->withErrors([
                'extension_reason' => "Kategori ini memiliki batas durasi baku {$maxHours} jam. Isi alasan perpanjangan untuk durasi lebih lama.",
            ]);
        }

        $status = ContentStatus::from($validated['status']);
        if ($status === ContentStatus::Published && ! $user->hasPermission('content.manage', $mosque->id)) {
            $status = ContentStatus::Draft;
        }

        $announcement = DB::transaction(function () use ($mosque, $user, $validated, $category, $startsAt, $endsAt, $status, $request): Announcement {
            $contentItem = ContentItem::query()->create([
                'mosque_id' => $mosque->id,
                'type' => $category === AnnouncementCategory::Lelayu ? ContentType::Lelayu : ContentType::Announcement,
                'title' => trim($validated['title']),
                'body' => HtmlSanitizer::sanitize($validated['body']),
                'language' => $mosque->display_language ?: 'id',
                'status' => $status,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'priority' => $validated['severity'] === NoticeSeverity::Urgent->value ? 80 : 10,
                'created_by' => $user->id,
                'published_by' => $status === ContentStatus::Published ? $user->id : null,
                'published_at' => $status === ContentStatus::Published ? now()->utc() : null,
            ]);

            return Announcement::query()->create([
                'mosque_id' => $mosque->id,
                'content_item_id' => $contentItem->id,
                'category' => $category,
                'severity' => $validated['severity'],
                'show_on_reconnect' => $request->boolean('show_on_reconnect'),
                'extension_reason' => $validated['extension_reason'] ?? null,
                'poster_media_id' => $validated['poster_media_id'] ?? null,
                'public_contact_confirmed' => $request->boolean('public_contact_confirmed'),
                'public_contact_info' => $request->boolean('public_contact_confirmed') ? ($validated['public_contact_info'] ?? null) : null,
            ]);
        });

        $this->mediaService->syncUsage($announcement->poster_media_id, Announcement::class, $announcement->id, 'poster');
        $this->audit->record('announcement.created', $mosque->id, $user, target: $announcement, after: ['title' => $validated['title'], 'category' => $category->value]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.announcements.index')->with('status', __('masjid.messages.saved'));
    }

    public function edit(Request $request, Announcement $announcement): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        abort_unless($announcement->mosque_id === $mosque->id, 404);
        $announcement->load('contentItem');

        $media = MediaAsset::query()->forMosque($mosque->id)->where('status', 'approved')->where('kind', 'image')->orderByDesc('created_at')->get();

        return view('admin.announcements.form', [
            'announcement' => $announcement,
            'contentItem' => $announcement->contentItem,
            'categories' => AnnouncementCategory::cases(),
            'severities' => [NoticeSeverity::Standard, NoticeSeverity::Urgent],
            'statuses' => ContentStatus::cases(),
            'mediaAssets' => $media,
        ]);
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($announcement->mosque_id === $mosque->id, 404);

        $validated = $this->validateAnnouncement($request, $mosque);
        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $category = AnnouncementCategory::from($validated['category']);
        $startsAt = CarbonImmutable::parse($validated['starts_at'], $tz)->utc();
        $endsAt = CarbonImmutable::parse($validated['ends_at'], $tz)->utc();

        $maxHours = $category->defaultMaxHours();
        if ($startsAt->diffInHours($endsAt) > $maxHours && trim((string) ($validated['extension_reason'] ?? '')) === '') {
            return back()->withInput()->withErrors([
                'extension_reason' => "Kategori ini memiliki batas durasi baku {$maxHours} jam. Isi alasan perpanjangan untuk durasi lebih lama.",
            ]);
        }

        $status = ContentStatus::from($validated['status']);
        if ($status === ContentStatus::Published && ! $user->hasPermission('content.manage', $mosque->id)) {
            $status = ContentStatus::Draft;
        }

        DB::transaction(function () use ($announcement, $user, $validated, $category, $startsAt, $endsAt, $status, $request): void {
            $announcement->contentItem->update([
                'title' => trim($validated['title']),
                'body' => HtmlSanitizer::sanitize($validated['body']),
                'status' => $status,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'priority' => $validated['severity'] === NoticeSeverity::Urgent->value ? 80 : 10,
                'published_by' => $status === ContentStatus::Published ? ($announcement->contentItem->published_by ?? $user->id) : $announcement->contentItem->published_by,
                'published_at' => $status === ContentStatus::Published ? ($announcement->contentItem->published_at ?? now()->utc()) : $announcement->contentItem->published_at,
            ]);

            $announcement->update([
                'category' => $category,
                'severity' => $validated['severity'],
                'show_on_reconnect' => $request->boolean('show_on_reconnect'),
                'extension_reason' => $validated['extension_reason'] ?? null,
                'poster_media_id' => $validated['poster_media_id'] ?? null,
                'public_contact_confirmed' => $request->boolean('public_contact_confirmed'),
                'public_contact_info' => $request->boolean('public_contact_confirmed') ? ($validated['public_contact_info'] ?? null) : null,
            ]);
        });

        $this->mediaService->syncUsage($announcement->poster_media_id, Announcement::class, $announcement->id, 'poster');
        $this->audit->record('announcement.updated', $mosque->id, $user, target: $announcement, after: ['title' => $validated['title'], 'status' => $status->value]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.announcements.index')->with('status', __('masjid.messages.saved'));
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($announcement->mosque_id === $mosque->id, 404);

        $this->mediaService->syncUsage(null, Announcement::class, $announcement->id, 'poster');
        $announcement->contentItem->update(['status' => ContentStatus::Archived]);
        $announcement->contentItem->delete();

        $this->audit->record('announcement.archived', $mosque->id, $user, target: $announcement);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.announcements.index')->with('status', __('masjid.messages.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAnnouncement(Request $request, Mosque $mosque): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:1500'],
            'category' => ['required', Rule::in(array_column(AnnouncementCategory::cases(), 'value'))],
            'severity' => ['required', Rule::in([NoticeSeverity::Standard->value, NoticeSeverity::Urgent->value])],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'extension_reason' => ['nullable', 'string', 'max:500'],
            'poster_media_id' => ['nullable', Rule::exists('media_assets', 'id')->where('mosque_id', $mosque->id)->where('status', 'approved')],
            'public_contact_confirmed' => ['nullable', 'boolean'],
            'public_contact_info' => ['nullable', 'string', 'max:160'],
            'status' => ['required', Rule::in(array_column(ContentStatus::cases(), 'value'))],
        ]);
    }
}

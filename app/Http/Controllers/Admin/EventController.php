<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\EventAudience;
use App\Enums\EventCategory;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\Event;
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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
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

        $search = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');
        $status = (string) $request->query('status', '');
        $sortMap = [
            'starts_at' => 'events.starts_at',
            'created_at' => 'events.created_at',
        ];
        $sortKey = array_key_exists((string) $request->query('sort'), $sortMap) ? (string) $request->query('sort') : 'starts_at';
        $direction = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->query('per_page', 25), config('masjid.pagination.allowed_per_page'), true)
            ? (int) $request->query('per_page', 25)
            : 25;

        $query = Event::query()
            ->forMosque($mosque->id)
            ->with(['contentItem', 'poster'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('speaker_name', 'like', "%{$search}%")
                        ->orWhere('theme', 'like', "%{$search}%")
                        ->orWhere('venue', 'like', "%{$search}%")
                        ->orWhereHas('contentItem', fn ($ci) => $ci->where('title', 'like', "%{$search}%"));
                });
            })
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($status !== '', fn ($q) => $q->whereHas('contentItem', fn ($ci) => $ci->where('status', $status)))
            ->orderBy($sortMap[$sortKey], $direction);

        return view('admin.events.index', [
            'events' => $query->paginate($perPage)->withQueryString(),
            'categories' => EventCategory::cases(),
            'statuses' => ContentStatus::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $media = MediaAsset::query()->forMosque($mosque->id)->where('status', 'approved')->where('kind', 'image')->orderByDesc('created_at')->get();

        return view('admin.events.form', [
            'event' => new Event,
            'contentItem' => new ContentItem(['status' => ContentStatus::Draft]),
            'categories' => EventCategory::cases(),
            'audiences' => EventAudience::cases(),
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

        $validated = $this->validateEvent($request, $mosque);
        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $status = $this->resolveAllowedStatus($validated['status'], $user, $mosque);

        $event = DB::transaction(function () use ($mosque, $user, $validated, $tz, $status): Event {
            $startsAtUtc = CarbonImmutable::parse($validated['starts_at'], $tz)->utc();
            $endsAtUtc = CarbonImmutable::parse($validated['ends_at'], $tz)->utc();

            $contentItem = ContentItem::query()->create([
                'mosque_id' => $mosque->id,
                'type' => ContentType::Event,
                'title' => trim($validated['title']),
                'body' => HtmlSanitizer::sanitize($validated['description'] ?? null),
                'language' => $mosque->display_language ?: 'id',
                'status' => $status,
                'starts_at' => isset($validated['publish_at']) && $validated['publish_at'] !== ''
                    ? CarbonImmutable::parse($validated['publish_at'], $tz)->utc()
                    : null,
                'ends_at' => isset($validated['unpublish_at']) && $validated['unpublish_at'] !== ''
                    ? CarbonImmutable::parse($validated['unpublish_at'], $tz)->utc()
                    : $endsAtUtc,
                'publish_at' => isset($validated['publish_at']) && $validated['publish_at'] !== ''
                    ? CarbonImmutable::parse($validated['publish_at'], $tz)->utc()
                    : null,
                'unpublish_at' => isset($validated['unpublish_at']) && $validated['unpublish_at'] !== ''
                    ? CarbonImmutable::parse($validated['unpublish_at'], $tz)->utc()
                    : null,
                'created_by' => $user->id,
                'published_by' => $status === ContentStatus::Published ? $user->id : null,
                'published_at' => $status === ContentStatus::Published ? now()->utc() : null,
            ]);

            $baseSlug = Str::slug($validated['title']) ?: 'kegiatan';
            $slug = $baseSlug.'-'.Str::lower(Str::random(5));

            return Event::query()->create([
                'mosque_id' => $mosque->id,
                'content_item_id' => $contentItem->id,
                'slug' => $slug,
                'category' => $validated['category'],
                'speaker_name' => $validated['speaker_name'] ?? null,
                'theme' => $validated['theme'] ?? null,
                'book_title' => $validated['book_title'] ?? null,
                'audience' => $validated['audience'],
                'starts_at' => $startsAtUtc,
                'ends_at' => $endsAtUtc,
                'venue' => $validated['venue'] ?? null,
                'poster_media_id' => $validated['poster_media_id'] ?? null,
            ]);
        });

        $this->mediaService->syncUsage($event->poster_media_id, Event::class, $event->id, 'poster');
        $this->audit->record('event.created', $mosque->id, $user, target: $event, after: ['title' => $validated['title'], 'status' => $status->value]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.events.index')->with('status', __('masjid.messages.saved'));
    }

    public function edit(Request $request, Event $event): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        abort_unless($event->mosque_id === $mosque->id, 404);
        $event->load('contentItem');

        $media = MediaAsset::query()->forMosque($mosque->id)->where('status', 'approved')->where('kind', 'image')->orderByDesc('created_at')->get();

        return view('admin.events.form', [
            'event' => $event,
            'contentItem' => $event->contentItem,
            'categories' => EventCategory::cases(),
            'audiences' => EventAudience::cases(),
            'statuses' => ContentStatus::cases(),
            'mediaAssets' => $media,
        ]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($event->mosque_id === $mosque->id, 404);

        $validated = $this->validateEvent($request, $mosque);
        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $status = $this->resolveAllowedStatus($validated['status'], $user, $mosque);

        $before = ['title' => $event->contentItem->title, 'status' => $event->contentItem->status->value];

        DB::transaction(function () use ($event, $user, $validated, $tz, $status): void {
            $startsAtUtc = CarbonImmutable::parse($validated['starts_at'], $tz)->utc();
            $endsAtUtc = CarbonImmutable::parse($validated['ends_at'], $tz)->utc();

            $event->contentItem->update([
                'title' => trim($validated['title']),
                'body' => HtmlSanitizer::sanitize($validated['description'] ?? null),
                'status' => $status,
                'starts_at' => isset($validated['publish_at']) && $validated['publish_at'] !== ''
                    ? CarbonImmutable::parse($validated['publish_at'], $tz)->utc()
                    : null,
                'ends_at' => isset($validated['unpublish_at']) && $validated['unpublish_at'] !== ''
                    ? CarbonImmutable::parse($validated['unpublish_at'], $tz)->utc()
                    : $endsAtUtc,
                'publish_at' => isset($validated['publish_at']) && $validated['publish_at'] !== ''
                    ? CarbonImmutable::parse($validated['publish_at'], $tz)->utc()
                    : null,
                'unpublish_at' => isset($validated['unpublish_at']) && $validated['unpublish_at'] !== ''
                    ? CarbonImmutable::parse($validated['unpublish_at'], $tz)->utc()
                    : null,
                'published_by' => $status === ContentStatus::Published ? ($event->contentItem->published_by ?? $user->id) : $event->contentItem->published_by,
                'published_at' => $status === ContentStatus::Published ? ($event->contentItem->published_at ?? now()->utc()) : $event->contentItem->published_at,
            ]);

            $event->update([
                'category' => $validated['category'],
                'speaker_name' => $validated['speaker_name'] ?? null,
                'theme' => $validated['theme'] ?? null,
                'book_title' => $validated['book_title'] ?? null,
                'audience' => $validated['audience'],
                'starts_at' => $startsAtUtc,
                'ends_at' => $endsAtUtc,
                'venue' => $validated['venue'] ?? null,
                'poster_media_id' => $validated['poster_media_id'] ?? null,
            ]);
        });

        $this->mediaService->syncUsage($event->poster_media_id, Event::class, $event->id, 'poster');
        $this->audit->record('event.updated', $mosque->id, $user, target: $event, before: $before, after: ['title' => $validated['title'], 'status' => $status->value]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.events.index')->with('status', __('masjid.messages.saved'));
    }

    public function duplicate(Request $request, Event $event): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($event->mosque_id === $mosque->id, 404);
        $event->load('contentItem');

        $copy = DB::transaction(function () use ($mosque, $user, $event): Event {
            $item = ContentItem::query()->create([
                'mosque_id' => $mosque->id,
                'type' => ContentType::Event,
                'title' => Str::limit($event->contentItem->title.' (Salinan)', 160, ''),
                'body' => $event->contentItem->body,
                'language' => $event->contentItem->language,
                'status' => ContentStatus::Draft,
                'created_by' => $user->id,
            ]);

            return Event::query()->create([
                'mosque_id' => $mosque->id,
                'content_item_id' => $item->id,
                'slug' => Str::slug($item->title).'-'.Str::lower(Str::random(5)),
                'category' => $event->category,
                'speaker_name' => $event->speaker_name,
                'theme' => $event->theme,
                'book_title' => $event->book_title,
                'audience' => $event->audience,
                'starts_at' => now()->utc()->addDays(7),
                'ends_at' => now()->utc()->addDays(7)->addHours(2),
                'venue' => $event->venue,
                'poster_media_id' => $event->poster_media_id,
            ]);
        });

        $this->audit->record('event.duplicated', $mosque->id, $user, target: $copy);

        return redirect()->route('admin.events.edit', $copy)->with('status', 'Salinan draf kegiatan dibuat. Sesuaikan tanggal lalu simpan.');
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($event->mosque_id === $mosque->id, 404);

        $this->mediaService->syncUsage(null, Event::class, $event->id, 'poster');
        $event->contentItem->update(['status' => ContentStatus::Archived]);
        $event->contentItem->delete();

        $this->audit->record('event.archived', $mosque->id, $user, target: $event);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.events.index')->with('status', __('masjid.messages.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateEvent(Request $request, Mosque $mosque): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_column(EventCategory::cases(), 'value'))],
            'description' => ['nullable', 'string', 'max:3000'],
            'speaker_name' => ['nullable', 'string', 'max:160'],
            'theme' => ['nullable', 'string', 'max:200'],
            'book_title' => ['nullable', 'string', 'max:200'],
            'audience' => ['required', Rule::in(array_column(EventAudience::cases(), 'value'))],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'venue' => ['nullable', 'string', 'max:160'],
            'poster_media_id' => ['nullable', Rule::exists('media_assets', 'id')->where('mosque_id', $mosque->id)->where('status', 'approved')],
            'status' => ['required', Rule::in(array_column(ContentStatus::cases(), 'value'))],
            'publish_at' => ['nullable', 'date'],
            'unpublish_at' => ['nullable', 'date', 'after:publish_at'],
        ]);
    }

    private function resolveAllowedStatus(string $requestedStatus, User $user, Mosque $mosque): ContentStatus
    {
        $status = ContentStatus::from($requestedStatus);

        if ($status === ContentStatus::Published && ! $user->hasPermission('content.manage', $mosque->id)) {
            return ContentStatus::Draft;
        }

        return $status;
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\EducationType;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\EducationItem;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EducationController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $items = EducationItem::query()
            ->forMosque($mosque->id)
            ->with(['contentItem', 'reviewer'])
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.education.index', ['items' => $items]);
    }

    public function create(): View
    {
        return view('admin.education.form', [
            'education' => new EducationItem,
            'contentItem' => new ContentItem(['status' => ContentStatus::Draft]),
            'types' => EducationType::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateEducation($request);

        $item = DB::transaction(function () use ($mosque, $user, $validated): EducationItem {
            $contentItem = ContentItem::query()->create([
                'mosque_id' => $mosque->id,
                'type' => ContentType::Education,
                'title' => trim($validated['title']),
                'body' => trim($validated['translation']),
                'language' => $mosque->display_language ?: 'id',
                'status' => ContentStatus::Draft,
                'created_by' => $user->id,
            ]);

            return EducationItem::query()->create([
                'mosque_id' => $mosque->id,
                'content_item_id' => $contentItem->id,
                'education_type' => $validated['education_type'],
                'arabic_text' => $validated['arabic_text'] ?? null,
                'translation' => trim($validated['translation']),
                'source_name' => trim($validated['source_name']),
                'reference' => trim($validated['reference']),
                'grade' => $validated['grade'] ?? null,
                'context_note' => $validated['context_note'] ?? null,
            ]);
        });

        $this->audit->record('education.created', $mosque->id, $user, target: $item, after: ['title' => $validated['title'], 'source' => $validated['source_name']]);

        return redirect()->route('admin.education.index')->with('status', 'Draf edukasi disimpan. Peninjau berwenang wajib menyetujui sumber sebelum dipublikasikan ke TV.');
    }

    public function edit(Request $request, EducationItem $education): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        abort_unless($education->mosque_id === $mosque->id, 404);
        $education->load('contentItem');

        return view('admin.education.form', [
            'education' => $education,
            'contentItem' => $education->contentItem,
            'types' => EducationType::cases(),
        ]);
    }

    public function update(Request $request, EducationItem $education): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($education->mosque_id === $mosque->id, 404);

        $validated = $this->validateEducation($request);

        DB::transaction(function () use ($education, $validated): void {
            // Any edit resets review status so source text must be re-approved before publication
            $education->contentItem->update([
                'title' => trim($validated['title']),
                'body' => trim($validated['translation']),
                'status' => ContentStatus::Draft,
            ]);

            $education->update([
                'education_type' => $validated['education_type'],
                'arabic_text' => $validated['arabic_text'] ?? null,
                'translation' => trim($validated['translation']),
                'source_name' => trim($validated['source_name']),
                'reference' => trim($validated['reference']),
                'grade' => $validated['grade'] ?? null,
                'context_note' => $validated['context_note'] ?? null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);
        });

        $this->audit->record('education.updated', $mosque->id, $user, target: $education);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.education.index')->with('status', 'Perubahan disimpan sebagai draf untuk ditinjau ulang sebelum publikasi.');
    }

    public function reviewAndPublish(Request $request, EducationItem $education): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($education->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('education.review', $mosque->id), 403);

        DB::transaction(function () use ($education, $user): void {
            $education->update([
                'reviewed_by' => $user->id,
                'reviewed_at' => now()->utc(),
            ]);

            $education->contentItem->update([
                'status' => ContentStatus::Published,
                'published_by' => $user->id,
                'published_at' => now()->utc(),
            ]);
        });

        $this->audit->record('education.reviewed_and_published', $mosque->id, $user, target: $education);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.published_live'));
    }

    public function destroy(Request $request, EducationItem $education): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($education->mosque_id === $mosque->id, 404);

        $education->contentItem->update(['status' => ContentStatus::Archived]);
        $education->contentItem->delete();
        $this->audit->record('education.archived', $mosque->id, $user, target: $education);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.education.index')->with('status', __('masjid.messages.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateEducation(Request $request): array
    {
        $type = (string) $request->input('education_type');

        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'education_type' => ['required', Rule::in(array_column(EducationType::cases(), 'value'))],
            'arabic_text' => [
                in_array($type, [EducationType::QuranVerse->value, EducationType::Hadith->value], true) ? 'required' : 'nullable',
                'string',
                'max:4000',
            ],
            'translation' => ['required', 'string', 'max:3000'],
            'source_name' => ['required', 'string', 'max:160'],
            'reference' => ['required', 'string', 'max:80'],
            'grade' => [$type === EducationType::Hadith->value ? 'required' : 'nullable', 'string', 'max:100'],
            'context_note' => ['nullable', 'string', 'max:500'],
        ]);
    }
}

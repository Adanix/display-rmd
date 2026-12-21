<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RamadanActivityType;
use App\Http\Controllers\Controller;
use App\Models\Mosque;
use App\Models\RamadanActivity;
use App\Models\RamadanSeason;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RamadanController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly FinanceReportService $financeReportService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $seasons = RamadanSeason::query()
            ->forMosque($mosque->id)
            ->with(['activities' => fn ($q) => $q->orderBy('date')->orderBy('starts_at')])
            ->orderByDesc('hijri_year')
            ->get();

        return view('admin.ramadan.index', [
            'seasons' => $seasons,
            'activityTypes' => RamadanActivityType::cases(),
        ]);
    }

    public function storeSeason(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'hijri_year' => ['required', 'integer', 'between:1445,1500', Rule::unique('ramadan_seasons', 'hijri_year')->where('mosque_id', $mosque->id)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'eid_fitri_date' => ['nullable', 'date', 'after_or_equal:ends_on'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $season = RamadanSeason::query()->create(array_merge($validated, ['mosque_id' => $mosque->id]));

        $this->audit->record('ramadan.season_created', $mosque->id, $user, target: $season, after: $validated);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function updateSeason(Request $request, RamadanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'eid_fitri_date' => ['nullable', 'date'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $season->update($validated);
        $this->audit->record('ramadan.season_updated', $mosque->id, $user, target: $season, after: $validated);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function storeActivity(Request $request, RamadanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'activity_type' => ['required', Rule::in(array_column(RamadanActivityType::cases(), 'value'))],
            'title' => ['required', 'string', 'max:160'],
            'speaker_name' => ['nullable', 'string', 'max:160'],
            'date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'in:draft,published,cancelled'],
        ]);

        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $startsAt = CarbonImmutable::parse($validated['date'].' '.$validated['start_time'], $tz)->utc();
        $endsAt = isset($validated['end_time']) && $validated['end_time'] !== ''
            ? CarbonImmutable::parse($validated['date'].' '.$validated['end_time'], $tz)->utc()
            : null;

        $activity = RamadanActivity::query()->create([
            'mosque_id' => $mosque->id,
            'ramadan_season_id' => $season->id,
            'activity_type' => $validated['activity_type'],
            'title' => trim($validated['title']),
            'speaker_name' => $validated['speaker_name'] ?? null,
            'date' => $validated['date'],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'venue' => $validated['venue'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => $validated['status'],
        ]);

        $this->audit->record('ramadan.activity_created', $mosque->id, $user, target: $activity, after: ['title' => $activity->title, 'type' => $activity->activity_type->value]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function destroyActivity(Request $request, RamadanActivity $activity): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($activity->mosque_id === $mosque->id, 404);

        $activity->delete();
        $this->audit->record('ramadan.activity_deleted', $mosque->id, $user, target: RamadanActivity::class, targetId: $activity->id);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function finance(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        return view('admin.ramadan.finance', [
            'summary' => $this->financeReportService->ramadanFinanceSummary($mosque),
        ]);
    }
}

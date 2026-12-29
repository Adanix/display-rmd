<?php

namespace App\Http\Controllers\Admin;

use App\Enums\KultumSlot;
use App\Http\Controllers\Controller;
use App\Models\DisplaySetting;
use App\Models\KultumSchedule;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class KultumScheduleController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $slotFilter = (string) $request->query('slot', '');
        $validSlot = KultumSlot::tryFrom($slotFilter);

        $schedules = KultumSchedule::query()
            ->forMosque($mosque->id)
            ->when($validSlot !== null, fn ($q) => $q->forSlot($validSlot))
            ->orderBy('schedule_date')
            ->paginate(20)
            ->withQueryString();

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1]
        );
        $normalized = DisplaySetting::normalizeSettings($setting->settings ?? []);

        return view('admin.kultum-schedules.index', [
            'schedules' => $schedules,
            'activeSlot' => $validSlot?->value ?? '',
            'slots' => KultumSlot::cases(),
            'enabledSlideTypes' => $normalized['enabled_slide_types'],
        ]);
    }

    public function create(Request $request): View
    {
        $defaultSlot = KultumSlot::tryFrom((string) $request->query('slot', '')) ?? KultumSlot::MalamAhad;

        return view('admin.kultum-schedules.form', [
            'schedule' => new KultumSchedule([
                'slot' => $defaultSlot,
                'status' => 'published',
            ]),
            'slots' => KultumSlot::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateSchedule($request, $mosque);

        $schedule = KultumSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'slot' => $validated['slot'],
            'schedule_date' => $validated['schedule_date'],
            'speaker_name' => trim($validated['speaker_name']),
            'topic' => isset($validated['topic']) && trim((string) $validated['topic']) !== '' ? trim((string) $validated['topic']) : null,
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null,
            'status' => $validated['status'],
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->audit->record('kultum_schedule.created', $mosque->id, $user, target: $schedule, after: $schedule->only(['slot', 'schedule_date', 'speaker_name', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.kultum-schedules.index', ['slot' => $validated['slot']])->with('status', __('masjid.messages.saved'));
    }

    public function edit(Request $request, KultumSchedule $kultumSchedule): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        abort_unless($kultumSchedule->mosque_id === $mosque->id, 404);

        return view('admin.kultum-schedules.form', [
            'schedule' => $kultumSchedule,
            'slots' => KultumSlot::cases(),
        ]);
    }

    public function update(Request $request, KultumSchedule $kultumSchedule): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($kultumSchedule->mosque_id === $mosque->id, 404);

        $validated = $this->validateSchedule($request, $mosque, $kultumSchedule->id);
        $before = $kultumSchedule->only(['slot', 'schedule_date', 'speaker_name', 'status']);

        $kultumSchedule->update([
            'slot' => $validated['slot'],
            'schedule_date' => $validated['schedule_date'],
            'speaker_name' => trim($validated['speaker_name']),
            'topic' => isset($validated['topic']) && trim((string) $validated['topic']) !== '' ? trim((string) $validated['topic']) : null,
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null,
            'status' => $validated['status'],
            'updated_by' => $user->id,
        ]);

        $this->audit->record('kultum_schedule.updated', $mosque->id, $user, target: $kultumSchedule, before: $before, after: $kultumSchedule->only(['slot', 'schedule_date', 'speaker_name', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.kultum-schedules.index', ['slot' => $validated['slot']])->with('status', __('masjid.messages.saved'));
    }

    public function destroy(Request $request, KultumSchedule $kultumSchedule): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($kultumSchedule->mosque_id === $mosque->id, 404);

        $slot = $kultumSchedule->slot->value;
        $before = $kultumSchedule->only(['slot', 'schedule_date', 'speaker_name']);
        $id = $kultumSchedule->id;

        $kultumSchedule->delete();

        $this->audit->record('kultum_schedule.deleted', $mosque->id, $user, target: KultumSchedule::class, targetId: $id, before: $before);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.kultum-schedules.index', ['slot' => $slot])->with('status', __('masjid.messages.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedule(Request $request, Mosque $mosque, ?string $ignoreId = null): array
    {
        $slot = (string) $request->input('slot', '');

        return $request->validate([
            'slot' => ['required', Rule::in(array_column(KultumSlot::cases(), 'value'))],
            'schedule_date' => [
                'required',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, \Closure $fail) use ($mosque, $slot, $ignoreId): void {
                    $exists = KultumSchedule::query()
                        ->forMosque($mosque->id)
                        ->where('slot', $slot)
                        ->whereDate('schedule_date', (string) $value)
                        ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($exists) {
                        $fail('Jadwal kultum untuk sesi dan tanggal tersebut sudah ada.');
                    }
                },
            ],
            'speaker_name' => ['required', 'string', 'max:160'],
            'topic' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'in:draft,published,cancelled'],
        ]);
    }
}

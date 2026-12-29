<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DisplaySetting;
use App\Models\FridaySchedule;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Media\MediaProcessingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FridayScheduleController extends Controller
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

        $schedules = FridaySchedule::query()
            ->forMosque($mosque->id)
            ->orderByDesc('friday_date')
            ->paginate(15)
            ->withQueryString();

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1]
        );
        $normalized = DisplaySetting::normalizeSettings($setting->settings ?? []);

        return view('admin.friday-schedules.index', [
            'schedules' => $schedules,
            'fridaySlideEnabled' => (bool) ($normalized['enabled_slide_types']['friday_schedule'] ?? true),
        ]);
    }

    public function create(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        $formData = $this->buildFridayFormData($mosque);

        return view('admin.friday-schedules.form', [
            'schedule' => new FridaySchedule(['status' => 'published']),
            'fridayOptions' => $formData['options'],
            'defaultFridayDate' => $formData['default_date'],
            'takenUpcomingSchedules' => $formData['taken_upcoming'],
            'allFridaysTaken' => $formData['all_taken'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateSchedule($request, $mosque);
        $tz = $mosque->prayerRule?->timezone ?: $mosque->timezone;

        $khutbahAt = isset($validated['khutbah_time']) && $validated['khutbah_time'] !== ''
            ? CarbonImmutable::parse($validated['friday_date'].' '.$validated['khutbah_time'], $tz)->utc()
            : null;
        $prayerAt = isset($validated['prayer_time']) && $validated['prayer_time'] !== ''
            ? CarbonImmutable::parse($validated['friday_date'].' '.$validated['prayer_time'], $tz)->utc()
            : null;

        $khatibName = trim($validated['khatib_name']);
        $imamName = isset($validated['imam_name']) && trim((string) $validated['imam_name']) !== ''
            ? trim((string) $validated['imam_name'])
            : $khatibName;
        $muadzinName = isset($validated['muadzin_name']) && trim((string) $validated['muadzin_name']) !== ''
            ? trim((string) $validated['muadzin_name'])
            : null;

        $schedule = FridaySchedule::query()->create([
            'mosque_id' => $mosque->id,
            'friday_date' => $validated['friday_date'],
            'imam_name' => $imamName,
            'khatib_name' => $khatibName,
            'muadzin_name' => $muadzinName,
            'bilal_name' => isset($validated['bilal_name']) && trim((string) $validated['bilal_name']) !== '' ? trim((string) $validated['bilal_name']) : null,
            'khutbah_theme' => isset($validated['khutbah_theme']) && trim((string) $validated['khutbah_theme']) !== '' ? trim((string) $validated['khutbah_theme']) : null,
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null,
            'khutbah_starts_at' => $khutbahAt,
            'prayer_starts_at' => $prayerAt,
            'status' => $validated['status'],
            'poster_media_id' => $validated['poster_media_id'] ?? null,
            'published_at' => $validated['status'] === 'published' ? now()->utc() : null,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->mediaService->syncUsage($schedule->poster_media_id, FridaySchedule::class, $schedule->id, 'poster');
        $this->audit->record('friday_schedule.created', $mosque->id, $user, target: $schedule, after: $schedule->only(['friday_date', 'khatib_name', 'muadzin_name', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.friday-schedules.index')->with('status', __('masjid.messages.saved'));
    }

    public function edit(Request $request, FridaySchedule $fridaySchedule): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        abort_unless($fridaySchedule->mosque_id === $mosque->id, 404);

        $formData = $this->buildFridayFormData($mosque, $fridaySchedule);

        return view('admin.friday-schedules.form', [
            'schedule' => $fridaySchedule,
            'fridayOptions' => $formData['options'],
            'defaultFridayDate' => $formData['default_date'],
            'takenUpcomingSchedules' => $formData['taken_upcoming'],
            'allFridaysTaken' => $formData['all_taken'],
        ]);
    }

    public function update(Request $request, FridaySchedule $fridaySchedule): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($fridaySchedule->mosque_id === $mosque->id, 404);

        $validated = $this->validateSchedule($request, $mosque, $fridaySchedule->id);
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');

        $before = $fridaySchedule->only(['friday_date', 'khatib_name', 'muadzin_name', 'status']);
        $dateChanged = $fridaySchedule->friday_date?->format('Y-m-d') !== $validated['friday_date'];

        $khutbahAt = array_key_exists('khutbah_time', $validated)
            ? ($validated['khutbah_time'] !== null && $validated['khutbah_time'] !== ''
                ? CarbonImmutable::parse($validated['friday_date'].' '.$validated['khutbah_time'], $tz)->utc()
                : null)
            : ($dateChanged && $fridaySchedule->khutbah_starts_at !== null
                ? CarbonImmutable::parse($validated['friday_date'].' '.$fridaySchedule->khutbah_starts_at->setTimezone($tz)->format('H:i:s'), $tz)->utc()
                : $fridaySchedule->khutbah_starts_at);

        $prayerAt = array_key_exists('prayer_time', $validated)
            ? ($validated['prayer_time'] !== null && $validated['prayer_time'] !== ''
                ? CarbonImmutable::parse($validated['friday_date'].' '.$validated['prayer_time'], $tz)->utc()
                : null)
            : ($dateChanged && $fridaySchedule->prayer_starts_at !== null
                ? CarbonImmutable::parse($validated['friday_date'].' '.$fridaySchedule->prayer_starts_at->setTimezone($tz)->format('H:i:s'), $tz)->utc()
                : $fridaySchedule->prayer_starts_at);

        $khatibName = trim($validated['khatib_name']);
        $hadDistinctImam = $fridaySchedule->imam_name !== null
            && $fridaySchedule->imam_name !== ''
            && $fridaySchedule->imam_name !== $fridaySchedule->khatib_name;
        $imamName = isset($validated['imam_name']) && trim((string) $validated['imam_name']) !== ''
            ? trim((string) $validated['imam_name'])
            : ($hadDistinctImam ? $fridaySchedule->imam_name : $khatibName);
        $muadzinName = isset($validated['muadzin_name']) && trim((string) $validated['muadzin_name']) !== ''
            ? trim((string) $validated['muadzin_name'])
            : null;

        $fridaySchedule->update([
            'friday_date' => $validated['friday_date'],
            'imam_name' => $imamName,
            'khatib_name' => $khatibName,
            'muadzin_name' => $muadzinName,
            'bilal_name' => array_key_exists('bilal_name', $validated)
                ? (trim((string) $validated['bilal_name']) !== '' ? trim((string) $validated['bilal_name']) : null)
                : $fridaySchedule->bilal_name,
            'khutbah_theme' => array_key_exists('khutbah_theme', $validated)
                ? (trim((string) $validated['khutbah_theme']) !== '' ? trim((string) $validated['khutbah_theme']) : null)
                : $fridaySchedule->khutbah_theme,
            'notes' => array_key_exists('notes', $validated)
                ? (trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null)
                : $fridaySchedule->notes,
            'khutbah_starts_at' => $khutbahAt,
            'prayer_starts_at' => $prayerAt,
            'status' => $validated['status'],
            'poster_media_id' => array_key_exists('poster_media_id', $validated) ? ($validated['poster_media_id'] ?? null) : $fridaySchedule->poster_media_id,
            'published_at' => $validated['status'] === 'published' ? ($fridaySchedule->published_at ?? now()->utc()) : null,
            'updated_by' => $user->id,
        ]);

        $this->mediaService->syncUsage($fridaySchedule->poster_media_id, FridaySchedule::class, $fridaySchedule->id, 'poster');
        $this->audit->record('friday_schedule.updated', $mosque->id, $user, target: $fridaySchedule, before: $before, after: $fridaySchedule->only(['friday_date', 'khatib_name', 'muadzin_name', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.friday-schedules.index')->with('status', __('masjid.messages.saved'));
    }

    public function destroy(Request $request, FridaySchedule $fridaySchedule): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($fridaySchedule->mosque_id === $mosque->id, 404);

        $before = $fridaySchedule->only(['friday_date', 'khatib_name', 'muadzin_name']);
        $id = $fridaySchedule->id;

        $this->mediaService->syncUsage(null, FridaySchedule::class, $fridaySchedule->id, 'poster');
        $fridaySchedule->delete();

        $this->audit->record('friday_schedule.deleted', $mosque->id, $user, target: FridaySchedule::class, targetId: $id, before: $before);
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.friday-schedules.index')->with('status', __('masjid.messages.saved'));
    }

    /**
     * Build Friday-only date options for the next 52 weeks (including the current editing record's date if outside that window).
     *
     * @return array{
     *     options: list<array{date: string, label: string, is_taken: bool, existing_khatib: ?string, edit_url: ?string}>,
     *     default_date: ?string,
     *     taken_upcoming: list<array{date: string, label: string, is_taken: bool, existing_khatib: ?string, edit_url: ?string}>,
     *     all_taken: bool
     * }
     */
    private function buildFridayFormData(Mosque $mosque, ?FridaySchedule $editing = null): array
    {
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $firstFriday = $today->dayOfWeekIso === CarbonImmutable::FRIDAY
            ? $today
            : $today->next(CarbonImmutable::FRIDAY);

        /** @var array<string, CarbonImmutable> $candidateDates */
        $candidateDates = [];
        for ($i = 0; $i < 52; $i++) {
            $dt = $firstFriday->addWeeks($i);
            $candidateDates[$dt->format('Y-m-d')] = $dt;
        }

        if ($editing !== null && $editing->friday_date !== null) {
            $editDateStr = $editing->friday_date->format('Y-m-d');
            if (! isset($candidateDates[$editDateStr])) {
                $candidateDates[$editDateStr] = CarbonImmutable::createFromFormat('Y-m-d', $editDateStr, $tz)->startOfDay();
            }
        }

        ksort($candidateDates);

        $dateKeys = array_keys($candidateDates);
        $existingByDate = FridaySchedule::query()
            ->forMosque($mosque->id)
            ->whereDate('friday_date', '>=', $dateKeys[0])
            ->whereDate('friday_date', '<=', $dateKeys[count($dateKeys) - 1])
            ->get()
            ->keyBy(static fn (FridaySchedule $item): string => $item->friday_date->format('Y-m-d'));

        $options = [];
        $defaultDate = $editing?->friday_date?->format('Y-m-d');
        $takenUpcoming = [];

        foreach ($candidateDates as $dateStr => $carbonDate) {
            /** @var FridaySchedule|null $existing */
            $existing = $existingByDate->get($dateStr);
            $isTaken = $existing !== null && ($editing === null || $existing->id !== $editing->id);

            $option = [
                'date' => $dateStr,
                'label' => $carbonDate->translatedFormat('l, d F Y'),
                'is_taken' => $isTaken,
                'existing_khatib' => $isTaken ? $existing->khatib_name : null,
                'edit_url' => $isTaken ? route('admin.friday-schedules.edit', $existing) : null,
            ];

            $options[] = $option;

            if ($isTaken && count($takenUpcoming) < 6) {
                $takenUpcoming[] = $option;
            }

            if ($editing === null && $defaultDate === null && ! $isTaken) {
                $defaultDate = $dateStr;
            }
        }

        $allTaken = $editing === null && $defaultDate === null;

        return [
            'options' => $options,
            'default_date' => $defaultDate,
            'taken_upcoming' => $takenUpcoming,
            'all_taken' => $allTaken,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedule(Request $request, Mosque $mosque, ?string $ignoreId = null): array
    {
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');

        $prayerTimeRules = ['nullable', 'date_format:H:i'];
        if ($request->filled('khutbah_time') && $request->filled('prayer_time')) {
            $prayerTimeRules[] = 'after:khutbah_time';
        }

        return $request->validate([
            'friday_date' => [
                'required',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, \Closure $fail) use ($mosque, $ignoreId, $tz): void {
                    $dateStr = (string) $value;
                    $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $dateStr, $tz);

                    if ($parsed === false || $parsed->format('Y-m-d') !== $dateStr) {
                        $fail('Format tanggal jadwal Sholat Jumat tidak valid.');

                        return;
                    }

                    if ($parsed->dayOfWeekIso !== CarbonImmutable::FRIDAY) {
                        $fail('Tanggal jadwal harus jatuh pada hari Jumat.');

                        return;
                    }

                    $exists = FridaySchedule::query()
                        ->forMosque($mosque->id)
                        ->whereDate('friday_date', $dateStr)
                        ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($exists) {
                        $fail('Jadwal Sholat Jumat untuk tanggal tersebut sudah terisi. Silakan ubah pada jadwal yang sudah dibuat.');
                    }
                },
            ],
            'khatib_name' => ['required', 'string', 'max:160'],
            'imam_name' => ['nullable', 'string', 'max:160'],
            'muadzin_name' => ['nullable', 'string', 'max:160'],
            'bilal_name' => ['nullable', 'string', 'max:160'],
            'khutbah_theme' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
            'khutbah_time' => ['nullable', 'date_format:H:i'],
            'prayer_time' => $prayerTimeRules,
            'status' => ['required', 'in:draft,published,cancelled'],
            'poster_media_id' => [
                'nullable',
                Rule::exists('media_assets', 'id')
                    ->where('mosque_id', $mosque->id)
                    ->where('status', 'approved')
                    ->whereIn('kind', ['image', 'poster'])
                    ->whereNull('deleted_at'),
            ],
        ]);
    }
}

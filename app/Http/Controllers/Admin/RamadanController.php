<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RamadanActivityType;
use App\Http\Controllers\Controller;
use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\RamadanActivity;
use App\Models\RamadanSeason;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceReportService;
use App\Services\Prayer\KhgtRamadanCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class RamadanController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly FinanceReportService $financeReportService,
        private readonly KhgtRamadanCalendarService $khgtRamadanService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $seasons = RamadanSeason::query()
            ->forMosque($mosque->id)
            ->with(['activities' => fn ($q) => $q->orderBy('ramadan_day')->orderBy('date')->orderBy('starts_at')])
            ->orderByDesc('hijri_year')
            ->get();

        $requestedSeasonId = (string) $request->query('season', '');
        $activeSeason = $requestedSeasonId !== ''
            ? $seasons->firstWhere('id', $requestedSeasonId)
            : null;
        $activeSeason ??= $seasons->firstWhere('status', 'published') ?? $seasons->first();

        $allowedTabs = ['tarawih', 'kuliah_subuh', 'buka_bersama', 'lainnya', 'pengaturan'];
        $activeTab = (string) $request->query('tab', 'tarawih');
        if (! in_array($activeTab, $allowedTabs, true)) {
            $activeTab = 'tarawih';
        }

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1]
        );
        $normalized = DisplaySetting::normalizeSettings($setting->settings ?? []);

        $tarawihByDay = [];
        $kuliahSubuhByDay = [];
        $bukaBersamaByDate = [];
        $otherActivities = collect();
        $ramadanDays = [];
        $ramadanFridays = [];

        if ($activeSeason !== null) {
            $ramadanDays = $activeSeason->ramadanDaysList();
            $ramadanFridays = $activeSeason->ramadanFridaysList();

            foreach ($activeSeason->activities as $act) {
                if ($act->activity_type === RamadanActivityType::Tarawih) {
                    $dayKey = $act->ramadan_day ?? null;
                    if ($dayKey !== null && ! isset($tarawihByDay[$dayKey])) {
                        $tarawihByDay[$dayKey] = $act;
                    }
                } elseif ($act->activity_type === RamadanActivityType::KuliahSubuh) {
                    $dayKey = $act->ramadan_day ?? null;
                    if ($dayKey !== null && ! isset($kuliahSubuhByDay[$dayKey])) {
                        $kuliahSubuhByDay[$dayKey] = $act;
                    }
                } elseif ($act->activity_type === RamadanActivityType::FridayIftarGathering) {
                    $dateKey = $act->date->format('Y-m-d');
                    if (! isset($bukaBersamaByDate[$dateKey])) {
                        $bukaBersamaByDate[$dateKey] = $act;
                    }
                } else {
                    $otherActivities->push($act);
                }
            }
        }

        return view('admin.ramadan.index', [
            'seasons' => $seasons,
            'activeSeason' => $activeSeason,
            'activeTab' => $activeTab,
            'ramadanDays' => $ramadanDays,
            'ramadanFridays' => $ramadanFridays,
            'tarawihByDay' => $tarawihByDay,
            'kuliahSubuhByDay' => $kuliahSubuhByDay,
            'bukaBersamaByDate' => $bukaBersamaByDate,
            'otherActivities' => $otherActivities,
            'activityTypes' => RamadanActivityType::cases(),
            'enabledSlideTypes' => $normalized['enabled_slide_types'],
        ]);
    }

    public function syncSeasonFromKhgt(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'hijri_year' => ['required', 'integer', 'between:1445,1500'],
            'status' => ['nullable', 'in:draft,published,archived'],
        ]);

        try {
            $season = $this->khgtRamadanService->syncOrCreateSeason(
                mosque: $mosque,
                hijriYear: (int) $validated['hijri_year'],
                status: $validated['status'] ?? 'published',
                actor: $user,
            );
        } catch (Throwable $e) {
            return back()
                ->withInput()
                ->with('error', 'Gagal mengambil kalender Ramadhan dari API KHGT Muhammadiyah: '.$e->getMessage().' Anda tetap dapat menginput tanggal secara manual.');
        }

        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $season->id, 'tab' => 'tarawih'])
            ->with('status', "Kalender Ramadhan {$season->hijri_year} H berhasil disinkronkan dari API KHGT Muhammadiyah ({$season->effectiveDurationDays()} hari: {$season->starts_on->translatedFormat('d M Y')} – {$season->ends_on->translatedFormat('d M Y')}).");
    }

    public function resyncSeasonFromKhgt(Request $request, RamadanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        try {
            $updated = $this->khgtRamadanService->syncOrCreateSeason(
                mosque: $mosque,
                hijriYear: (int) $season->hijri_year,
                status: null,
                actor: $user,
            );
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal menyinkronkan ulang KHGT: '.$e->getMessage());
        }

        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $updated->id, 'tab' => $request->input('tab', 'tarawih')])
            ->with('status', "Durasi Ramadhan {$updated->hijri_year} H diperbarui dari API KHGT Muhammadiyah ({$updated->effectiveDurationDays()} hari).");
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
            'pre_ramadan_display_days' => ['nullable', 'integer', 'between:0,60'],
            'force_show_now' => ['nullable', 'boolean'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $start = CarbonImmutable::parse($validated['starts_on']);
        $end = CarbonImmutable::parse($validated['ends_on']);
        $durationDays = max(1, min(30, ((int) $start->diffInDays($end, false)) + 1));

        $season = RamadanSeason::query()->create([
            'mosque_id' => $mosque->id,
            'hijri_year' => (int) $validated['hijri_year'],
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'],
            'eid_fitri_date' => $validated['eid_fitri_date'] ?? $end->addDay()->format('Y-m-d'),
            'duration_days' => $durationDays,
            'calendar_source' => 'manual',
            'pre_ramadan_display_days' => (int) ($validated['pre_ramadan_display_days'] ?? 7),
            'force_show_now' => $request->boolean('force_show_now'),
            'status' => $validated['status'],
        ]);

        $this->audit->record('ramadan.season_created', $mosque->id, $user, target: $season, after: $validated);
        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $season->id, 'tab' => 'tarawih'])
            ->with('status', __('masjid.messages.saved'));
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
            'pre_ramadan_display_days' => ['nullable', 'integer', 'between:0,60'],
            'force_show_now' => ['nullable', 'boolean'],
            'tarawih_use_prayer_schedule' => ['nullable', 'boolean'],
            'tarawih_after_isya_minutes' => ['nullable', 'integer', 'between:30,180'],
            'tarawih_switch_time' => ['nullable', 'date_format:H:i'],
            'kuliah_subuh_switch_time' => ['nullable', 'date_format:H:i'],
            'buka_bersama_switch_time' => ['nullable', 'date_format:H:i'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $start = CarbonImmutable::parse($validated['starts_on']);
        $end = CarbonImmutable::parse($validated['ends_on']);
        $durationDays = max(1, min(30, ((int) $start->diffInDays($end, false)) + 1));

        $season->update([
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'],
            'eid_fitri_date' => $validated['eid_fitri_date'] ?? $season->eid_fitri_date,
            'duration_days' => $durationDays,
            'pre_ramadan_display_days' => (int) ($validated['pre_ramadan_display_days'] ?? $season->pre_ramadan_display_days ?? 7),
            'force_show_now' => $request->has('force_show_now') ? $request->boolean('force_show_now') : $season->force_show_now,
            'tarawih_use_prayer_schedule' => $request->has('tarawih_use_prayer_schedule')
                ? $request->boolean('tarawih_use_prayer_schedule')
                : $season->tarawih_use_prayer_schedule,
            'tarawih_after_isya_minutes' => (int) ($validated['tarawih_after_isya_minutes'] ?? $season->tarawih_after_isya_minutes ?? 90),
            'tarawih_switch_time' => $validated['tarawih_switch_time'] ?? $season->tarawih_switch_time ?? '21:00',
            'kuliah_subuh_switch_time' => $validated['kuliah_subuh_switch_time'] ?? $season->kuliah_subuh_switch_time ?? '06:15',
            'buka_bersama_switch_time' => $validated['buka_bersama_switch_time'] ?? $season->buka_bersama_switch_time ?? '18:30',
            'status' => $validated['status'],
        ]);

        $this->audit->record('ramadan.season_updated', $mosque->id, $user, target: $season, after: $season->only([
            'starts_on', 'ends_on', 'duration_days', 'pre_ramadan_display_days', 'force_show_now', 'status',
        ]));
        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $season->id, 'tab' => $request->input('tab', 'pengaturan')])
            ->with('status', __('masjid.messages.saved'));
    }

    public function saveTarawihBulk(Request $request, RamadanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'tarawih_use_prayer_schedule' => ['nullable', 'boolean'],
            'tarawih_after_isya_minutes' => ['nullable', 'integer', 'between:30,180'],
            'tarawih_switch_time' => ['nullable', 'date_format:H:i'],
            'rows' => ['required', 'array'],
            'rows.*.speaker_name' => ['nullable', 'string', 'max:160'],
            'rows.*.topic' => ['nullable', 'string', 'max:200'],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $days = $season->ramadanDaysList();
        $savedCount = 0;

        DB::transaction(function () use ($mosque, $season, $validated, $request, $days, $tz, &$savedCount): void {
            $season->update([
                'tarawih_use_prayer_schedule' => $request->boolean('tarawih_use_prayer_schedule', true),
                'tarawih_after_isya_minutes' => (int) ($validated['tarawih_after_isya_minutes'] ?? $season->tarawih_after_isya_minutes ?? 90),
                'tarawih_switch_time' => $validated['tarawih_switch_time'] ?? $season->tarawih_switch_time ?? '21:00',
            ]);

            $existingByDay = RamadanActivity::query()
                ->where('ramadan_season_id', $season->id)
                ->where('activity_type', RamadanActivityType::Tarawih->value)
                ->get()
                ->keyBy('ramadan_day');

            $validDayNumbers = [];

            foreach ($days as $dayInfo) {
                $dayNum = $dayInfo['ramadan_day'];
                $validDayNumbers[] = $dayNum;
                $rowInput = $validated['rows'][$dayNum] ?? $validated['rows'][(string) $dayNum] ?? [];
                $speaker = trim((string) ($rowInput['speaker_name'] ?? ''));
                $topic = trim((string) ($rowInput['topic'] ?? ''));
                $notes = trim((string) ($rowInput['notes'] ?? ''));

                /** @var RamadanActivity|null $existing */
                $existing = $existingByDay->get($dayNum);

                if ($speaker === '') {
                    $existing?->delete();

                    continue;
                }

                $tarawihDate = $dayInfo['tarawih_date'];
                $startsAt = CarbonImmutable::parse("{$tarawihDate} 19:30:00", $tz)->utc();

                $attrs = [
                    'mosque_id' => $mosque->id,
                    'ramadan_season_id' => $season->id,
                    'activity_type' => RamadanActivityType::Tarawih,
                    'ramadan_day' => $dayNum,
                    'title' => "Tarawih Malam ke-{$dayNum} Ramadhan {$season->hijri_year} H",
                    'speaker_name' => $speaker,
                    'topic' => $topic !== '' ? $topic : null,
                    'notes' => $notes !== '' ? $notes : null,
                    'date' => $tarawihDate,
                    'starts_at' => $startsAt,
                    'status' => 'published',
                ];

                if ($existing !== null) {
                    $existing->update($attrs);
                } else {
                    RamadanActivity::query()->create($attrs);
                }

                $savedCount++;
            }

            RamadanActivity::query()
                ->where('ramadan_season_id', $season->id)
                ->where('activity_type', RamadanActivityType::Tarawih->value)
                ->whereNotIn('ramadan_day', $validDayNumbers)
                ->delete();
        });

        $this->audit->record('ramadan.tarawih_bulk_saved', $mosque->id, $user, target: $season, after: [
            'hijri_year' => $season->hijri_year,
            'saved_nights' => $savedCount,
        ]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $season->id, 'tab' => 'tarawih'])
            ->with('status', "Jadwal penceramah Tarawih berhasil disimpan ({$savedCount} malam terisi) dan dipublikasikan ke layar TV.");
    }

    public function saveKuliahSubuhBulk(Request $request, RamadanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'kuliah_subuh_switch_time' => ['nullable', 'date_format:H:i'],
            'rows' => ['required', 'array'],
            'rows.*.speaker_name' => ['nullable', 'string', 'max:160'],
            'rows.*.mc_name' => ['nullable', 'string', 'max:160'],
            'rows.*.topic' => ['nullable', 'string', 'max:200'],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $days = $season->ramadanDaysList();
        $savedCount = 0;

        DB::transaction(function () use ($mosque, $season, $validated, $days, $tz, &$savedCount): void {
            if (! empty($validated['kuliah_subuh_switch_time'])) {
                $season->update(['kuliah_subuh_switch_time' => $validated['kuliah_subuh_switch_time']]);
            }

            $existingByDay = RamadanActivity::query()
                ->where('ramadan_season_id', $season->id)
                ->where('activity_type', RamadanActivityType::KuliahSubuh->value)
                ->get()
                ->keyBy('ramadan_day');

            $validDayNumbers = [];

            foreach ($days as $dayInfo) {
                $dayNum = $dayInfo['ramadan_day'];
                $validDayNumbers[] = $dayNum;
                $rowInput = $validated['rows'][$dayNum] ?? $validated['rows'][(string) $dayNum] ?? [];
                $speaker = trim((string) ($rowInput['speaker_name'] ?? ''));
                $mc = trim((string) ($rowInput['mc_name'] ?? ''));
                $topic = trim((string) ($rowInput['topic'] ?? ''));
                $notes = trim((string) ($rowInput['notes'] ?? ''));

                /** @var RamadanActivity|null $existing */
                $existing = $existingByDay->get($dayNum);

                if ($speaker === '' && $mc === '') {
                    $existing?->delete();

                    continue;
                }

                $gregorianDate = $dayInfo['gregorian_date'];
                $startsAt = CarbonImmutable::parse("{$gregorianDate} 05:00:00", $tz)->utc();

                $attrs = [
                    'mosque_id' => $mosque->id,
                    'ramadan_season_id' => $season->id,
                    'activity_type' => RamadanActivityType::KuliahSubuh,
                    'ramadan_day' => $dayNum,
                    'title' => "Kuliah Subuh {$dayNum} Ramadhan {$season->hijri_year} H",
                    'speaker_name' => $speaker !== '' ? $speaker : null,
                    'mc_name' => $mc !== '' ? $mc : null,
                    'topic' => $topic !== '' ? $topic : null,
                    'notes' => $notes !== '' ? $notes : null,
                    'date' => $gregorianDate,
                    'starts_at' => $startsAt,
                    'status' => 'published',
                ];

                if ($existing !== null) {
                    $existing->update($attrs);
                } else {
                    RamadanActivity::query()->create($attrs);
                }

                $savedCount++;
            }

            RamadanActivity::query()
                ->where('ramadan_season_id', $season->id)
                ->where('activity_type', RamadanActivityType::KuliahSubuh->value)
                ->whereNotIn('ramadan_day', $validDayNumbers)
                ->delete();
        });

        $this->audit->record('ramadan.kuliah_subuh_bulk_saved', $mosque->id, $user, target: $season, after: [
            'hijri_year' => $season->hijri_year,
            'saved_days' => $savedCount,
        ]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $season->id, 'tab' => 'kuliah_subuh'])
            ->with('status', "Jadwal Kuliah Subuh & Petugas MC berhasil disimpan ({$savedCount} hari terisi) dan dipublikasikan ke layar TV.");
    }

    public function saveBukaBersamaBulk(Request $request, RamadanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'buka_bersama_switch_time' => ['nullable', 'date_format:H:i'],
            'rows' => ['required', 'array'],
            'rows.*.title' => ['nullable', 'string', 'max:160'],
            'rows.*.speaker_name' => ['nullable', 'string', 'max:160'],
            'rows.*.mc_name' => ['nullable', 'string', 'max:160'],
            'rows.*.start_time' => ['nullable', 'date_format:H:i'],
            'rows.*.venue' => ['nullable', 'string', 'max:160'],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $fridays = $season->ramadanFridaysList();
        $savedCount = 0;

        DB::transaction(function () use ($mosque, $season, $validated, $fridays, $tz, &$savedCount): void {
            if (! empty($validated['buka_bersama_switch_time'])) {
                $season->update(['buka_bersama_switch_time' => $validated['buka_bersama_switch_time']]);
            }

            $existingByDate = RamadanActivity::query()
                ->where('ramadan_season_id', $season->id)
                ->where('activity_type', RamadanActivityType::FridayIftarGathering->value)
                ->get()
                ->keyBy(fn (RamadanActivity $a): string => $a->date->format('Y-m-d'));

            $validDates = [];

            foreach ($fridays as $friday) {
                $dateStr = $friday['gregorian_date'];
                $validDates[] = $dateStr;
                $rowInput = $validated['rows'][$dateStr] ?? [];
                $title = trim((string) ($rowInput['title'] ?? ''));
                $speaker = trim((string) ($rowInput['speaker_name'] ?? ''));
                $mc = trim((string) ($rowInput['mc_name'] ?? ''));
                $startTime = trim((string) ($rowInput['start_time'] ?? '16:30')) ?: '16:30';
                $venue = trim((string) ($rowInput['venue'] ?? ''));
                $notes = trim((string) ($rowInput['notes'] ?? ''));

                /** @var RamadanActivity|null $existing */
                $existing = $existingByDate->get($dateStr);

                if ($title === '' && $speaker === '' && $mc === '') {
                    $existing?->delete();

                    continue;
                }

                $startsAt = CarbonImmutable::parse("{$dateStr} {$startTime}:00", $tz)->utc();

                $attrs = [
                    'mosque_id' => $mosque->id,
                    'ramadan_season_id' => $season->id,
                    'activity_type' => RamadanActivityType::FridayIftarGathering,
                    'ramadan_day' => $friday['ramadan_day'],
                    'title' => $title !== '' ? $title : "Buka Bersama Jumat ke-{$friday['friday_index']} Ramadhan",
                    'speaker_name' => $speaker !== '' ? $speaker : null,
                    'mc_name' => $mc !== '' ? $mc : null,
                    'venue' => $venue !== '' ? $venue : 'Serambi Masjid',
                    'notes' => $notes !== '' ? $notes : null,
                    'date' => $dateStr,
                    'starts_at' => $startsAt,
                    'status' => 'published',
                ];

                if ($existing !== null) {
                    $existing->update($attrs);
                } else {
                    RamadanActivity::query()->create($attrs);
                }

                $savedCount++;
            }

            RamadanActivity::query()
                ->where('ramadan_season_id', $season->id)
                ->where('activity_type', RamadanActivityType::FridayIftarGathering->value)
                ->whereNotIn('date', $validDates)
                ->delete();
        });

        $this->audit->record('ramadan.buka_bersama_bulk_saved', $mosque->id, $user, target: $season, after: [
            'hijri_year' => $season->hijri_year,
            'saved_fridays' => $savedCount,
        ]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $season->id, 'tab' => 'buka_bersama'])
            ->with('status', "Jadwal Buka Bersama Jumat Sore & Petugas MC berhasil disimpan ({$savedCount} Jumat terisi) dan dipublikasikan ke layar TV.");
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
            'mc_name' => ['nullable', 'string', 'max:160'],
            'topic' => ['nullable', 'string', 'max:200'],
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
            'speaker_name' => isset($validated['speaker_name']) && trim((string) $validated['speaker_name']) !== '' ? trim((string) $validated['speaker_name']) : null,
            'mc_name' => isset($validated['mc_name']) && trim((string) $validated['mc_name']) !== '' ? trim((string) $validated['mc_name']) : null,
            'topic' => isset($validated['topic']) && trim((string) $validated['topic']) !== '' ? trim((string) $validated['topic']) : null,
            'date' => $validated['date'],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'venue' => $validated['venue'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => $validated['status'],
        ]);

        $this->audit->record('ramadan.activity_created', $mosque->id, $user, target: $activity, after: ['title' => $activity->title, 'type' => $activity->activity_type->value]);
        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $season->id, 'tab' => 'lainnya'])
            ->with('status', __('masjid.messages.saved'));
    }

    public function destroyActivity(Request $request, RamadanActivity $activity): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($activity->mosque_id === $mosque->id, 404);

        $seasonId = $activity->ramadan_season_id;
        $activity->delete();
        $this->audit->record('ramadan.activity_deleted', $mosque->id, $user, target: RamadanActivity::class, targetId: $activity->id);
        $this->snapshotService->publish($mosque, $user);

        return redirect()
            ->route('admin.ramadan.index', ['season' => $seasonId, 'tab' => 'lainnya'])
            ->with('status', __('masjid.messages.saved'));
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

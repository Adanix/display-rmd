<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QurbanCowStatus;
use App\Http\Controllers\Controller;
use App\Models\Mosque;
use App\Models\QurbanCow;
use App\Models\QurbanSeason;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QurbanController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $seasons = QurbanSeason::query()
            ->forMosque($mosque->id)
            ->with(['cows' => fn ($q) => $q->orderBy('public_reference')])
            ->orderByDesc('hijri_year')
            ->get();

        return view('admin.qurban.index', [
            'seasons' => $seasons,
            'cowStatuses' => QurbanCowStatus::cases(),
        ]);
    }

    public function storeSeason(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'hijri_year' => ['required', 'integer', 'between:1445,1500', Rule::unique('qurban_seasons', 'hijri_year')->where('mosque_id', $mosque->id)],
            'eid_adha_date' => ['required', 'date'],
            'target_cows' => ['nullable', 'integer', 'min:1', 'max:500'],
            'slaughter_starts_at' => ['nullable', 'date'],
            'distribution_starts_at' => ['nullable', 'date'],
            'venue' => ['nullable', 'string', 'max:160'],
            'distribution_venue' => ['nullable', 'string', 'max:160'],
            'distribution_info' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:draft,published,archived'],
            'date_override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $tz = $mosque->timezone ?: 'Asia/Jakarta';

        $season = QurbanSeason::query()->create([
            'mosque_id' => $mosque->id,
            'hijri_year' => (int) $validated['hijri_year'],
            'eid_adha_date' => $validated['eid_adha_date'],
            'countdown_enabled' => $request->boolean('countdown_enabled', true),
            'show_confirmed_count' => $request->boolean('show_confirmed_count'),
            'target_cows' => $validated['target_cows'] ?? null,
            'slaughter_starts_at' => isset($validated['slaughter_starts_at']) && $validated['slaughter_starts_at'] !== ''
                ? CarbonImmutable::parse($validated['slaughter_starts_at'], $tz)->utc()
                : null,
            'distribution_starts_at' => isset($validated['distribution_starts_at']) && $validated['distribution_starts_at'] !== ''
                ? CarbonImmutable::parse($validated['distribution_starts_at'], $tz)->utc()
                : null,
            'venue' => $validated['venue'] ?? null,
            'distribution_venue' => $validated['distribution_venue'] ?? null,
            'distribution_info' => $validated['distribution_info'] ?? null,
            'status' => $validated['status'],
            'date_override_reason' => $validated['date_override_reason'] ?? null,
            'overridden_by' => isset($validated['date_override_reason']) && trim((string) $validated['date_override_reason']) !== '' ? $user->id : null,
        ]);

        $this->audit->record('qurban.season_created', $mosque->id, $user, target: $season, after: $season->only(['hijri_year', 'eid_adha_date', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function updateSeason(Request $request, QurbanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'eid_adha_date' => ['required', 'date'],
            'target_cows' => ['nullable', 'integer', 'min:1', 'max:500'],
            'venue' => ['nullable', 'string', 'max:160'],
            'distribution_venue' => ['nullable', 'string', 'max:160'],
            'distribution_info' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:draft,published,archived'],
            'date_override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $dateChanged = $season->eid_adha_date->format('Y-m-d') !== $validated['eid_adha_date'];
        if ($dateChanged && trim((string) ($validated['date_override_reason'] ?? '')) === '') {
            return back()->withErrors(['date_override_reason' => 'Perubahan tanggal Idul Adha wajib menyertakan alasan koreksi untuk audit.']);
        }

        $before = $season->only(['eid_adha_date', 'status', 'target_cows']);

        $season->update([
            'eid_adha_date' => $validated['eid_adha_date'],
            'countdown_enabled' => $request->boolean('countdown_enabled', true),
            'show_confirmed_count' => $request->boolean('show_confirmed_count'),
            'target_cows' => $validated['target_cows'] ?? null,
            'venue' => $validated['venue'] ?? null,
            'distribution_venue' => $validated['distribution_venue'] ?? null,
            'distribution_info' => $validated['distribution_info'] ?? null,
            'status' => $validated['status'],
            'date_override_reason' => $validated['date_override_reason'] ?? $season->date_override_reason,
            'overridden_by' => $dateChanged ? $user->id : $season->overridden_by,
        ]);

        $this->audit->record('qurban.season_updated', $mosque->id, $user, target: $season, before: $before, after: $season->only(['eid_adha_date', 'status', 'target_cows', 'date_override_reason']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function storeCow(Request $request, QurbanSeason $season): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($season->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'public_reference' => ['required', 'string', 'max:40', Rule::unique('qurban_cows', 'public_reference')->where('qurban_season_id', $season->id)],
            'status' => ['required', Rule::in([QurbanCowStatus::Pledged->value, QurbanCowStatus::Confirmed->value, QurbanCowStatus::Received->value])],
            'received_at' => ['required_if:status,received', 'nullable', 'date'],
            'participant_private_label' => ['nullable', 'string', 'max:160'],
            'public_name_consent' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $cow = QurbanCow::query()->create([
            'mosque_id' => $mosque->id,
            'qurban_season_id' => $season->id,
            'public_reference' => strtoupper(trim($validated['public_reference'])),
            'status' => $validated['status'],
            'received_at' => $validated['status'] === QurbanCowStatus::Received->value ? ($validated['received_at'] ?? now()->utc()) : null,
            'participant_private_label' => $validated['participant_private_label'] ?? null,
            'public_name_consent' => $request->boolean('public_name_consent', false),
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit->record('qurban.cow_added', $mosque->id, $user, target: $cow, after: ['public_reference' => $cow->public_reference, 'status' => $cow->status->value]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function updateCowStatus(Request $request, QurbanCow $cow): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($cow->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_column(QurbanCowStatus::cases(), 'value'))],
            'status_change_reason' => ['nullable', 'string', 'max:500'],
            'received_at' => ['nullable', 'date'],
        ]);

        $current = $cow->status;
        $next = QurbanCowStatus::from($validated['status']);
        $reason = trim((string) ($validated['status_change_reason'] ?? ''));

        if ($current === QurbanCowStatus::Received && $next !== QurbanCowStatus::Received) {
            return back()->withErrors(['status' => 'Sapi yang sudah berstatus diterima tidak dapat dikembalikan ke status sebelumnya.']);
        }

        if ($next === QurbanCowStatus::Cancelled && $reason === '') {
            return back()->withErrors(['status_change_reason' => 'Pembatalan sapi qurban wajib mencantumkan alasan.']);
        }

        if ($current === QurbanCowStatus::Pledged && $next === QurbanCowStatus::Received && $reason === '') {
            return back()->withErrors(['status_change_reason' => 'Perpindahan langsung dari Pendaftar ke Diterima memerlukan alasan audit.']);
        }

        $before = ['status' => $current->value, 'received_at' => $cow->received_at?->toIso8601String()];

        $cow->update([
            'status' => $next,
            'received_at' => $next === QurbanCowStatus::Received ? ($validated['received_at'] ?? now()->utc()) : $cow->received_at,
            'status_change_reason' => $reason !== '' ? $reason : $cow->status_change_reason,
        ]);

        $this->audit->record('qurban.cow_status_updated', $mosque->id, $user, target: $cow, before: $before, after: ['status' => $next->value, 'reason' => $reason]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }
}

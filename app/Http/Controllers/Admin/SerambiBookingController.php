<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SerambiBookingCategory;
use App\Enums\SerambiBookingStatus;
use App\Http\Controllers\Controller;
use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\SerambiBooking;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Support\MosqueTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SerambiBookingController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $statusFilter = (string) $request->query('status', '');
        $validStatus = SerambiBookingStatus::tryFrom($statusFilter);

        $bookings = SerambiBooking::query()
            ->forMosque($mosque->id)
            ->when($validStatus !== null, fn ($q) => $q->where('status', $validStatus->value))
            ->orderByDesc('booking_date')
            ->orderBy('starts_at')
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'all' => SerambiBooking::query()->forMosque($mosque->id)->count(),
            'approved' => SerambiBooking::query()->forMosque($mosque->id)->where('status', SerambiBookingStatus::Approved->value)->count(),
            'pending' => SerambiBooking::query()->forMosque($mosque->id)->where('status', SerambiBookingStatus::Pending->value)->count(),
            'rejected' => SerambiBooking::query()->forMosque($mosque->id)->whereIn('status', [
                SerambiBookingStatus::Rejected->value,
                SerambiBookingStatus::Cancelled->value,
            ])->count(),
        ];

        $setting = DisplaySetting::query()->firstOrCreate(
            ['mosque_id' => $mosque->id],
            ['settings' => DisplaySetting::defaultSettings(), 'version' => 1]
        );
        $normalized = DisplaySetting::normalizeSettings($setting->settings ?? []);

        return view('admin.serambi-bookings.index', [
            'bookings' => $bookings,
            'counts' => $counts,
            'activeStatus' => $validStatus?->value ?? '',
            'categories' => SerambiBookingCategory::cases(),
            'areas' => SerambiBooking::DEFAULT_AREAS,
            'serambiSlideEnabled' => (bool) ($normalized['enabled_slide_types']['serambi_booking'] ?? true),
            'publicBookingEnabled' => (bool) ($normalized['serambi_public_booking_enabled'] ?? true),
            'autoApprovePublic' => (bool) ($normalized['serambi_auto_approve_public'] ?? true),
            'publicBookingUrl' => route('serambi-booking.create'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateBooking($request);
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $tzAbbr = MosqueTimezone::abbreviation($tz);

        $startsAt = MosqueTimezone::localDateTimeToUtc($validated['booking_date'], $validated['start_time'], $tz);
        $endsAt = MosqueTimezone::localDateTimeToUtc($validated['booking_date'], $validated['end_time'], $tz);
        $areaName = SerambiBooking::normalizeAreaName($validated['area_name']);
        $statusValue = $validated['status'] ?? SerambiBookingStatus::Approved->value;

        $displayFromDate = ! empty($validated['display_from_date'])
            ? $validated['display_from_date']
            : $validated['booking_date'];

        /** @var array{conflict: ?SerambiBooking, booking: ?SerambiBooking} $outcome */
        $outcome = DB::transaction(function () use (
            $mosque,
            $user,
            $validated,
            $areaName,
            $startsAt,
            $endsAt,
            $tz,
            $statusValue,
            $displayFromDate,
            $request
        ): array {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

            if ($statusValue === SerambiBookingStatus::Approved->value) {
                $conflict = SerambiBooking::findConflictingBooking(
                    $mosque->id,
                    $validated['booking_date'],
                    $areaName,
                    $startsAt,
                    $endsAt,
                );

                if ($conflict !== null) {
                    return ['conflict' => $conflict, 'booking' => null];
                }
            }

            $booking = SerambiBooking::query()->create([
                'mosque_id' => $mosque->id,
                'booking_code' => SerambiBooking::generateBookingCode(CarbonImmutable::createFromFormat('!Y-m-d', $validated['booking_date'], $tz)),
                'event_name' => trim(strip_tags($validated['event_name'])),
                'category' => $validated['category'],
                'organizer_name' => trim(strip_tags($validated['organizer_name'])),
                'contact_name' => trim(strip_tags($validated['contact_name'])),
                'contact_phone' => trim(strip_tags($validated['contact_phone'])),
                'area_name' => $areaName,
                'booking_date' => $validated['booking_date'],
                'display_from_date' => $displayFromDate,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'estimated_participants' => $validated['estimated_participants'] ?? null,
                'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim(strip_tags((string) $validated['notes'])) : null,
                'status' => $statusValue,
                'show_on_tv' => $request->has('show_on_tv') ? $request->boolean('show_on_tv') : true,
                'submitted_via' => 'admin',
                'reviewed_by' => $statusValue === SerambiBookingStatus::Approved->value ? $user->id : null,
                'reviewed_at' => $statusValue === SerambiBookingStatus::Approved->value ? now()->utc() : null,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            return ['conflict' => null, 'booking' => $booking];
        });

        if ($outcome['conflict'] !== null) {
            $conflict = $outcome['conflict'];

            return back()->withInput()->withErrors([
                'start_time' => sprintf(
                    'Jadwal bentrok dengan "%s" (%s – %s %s) di %s.',
                    $conflict->event_name,
                    $conflict->starts_at->setTimezone($tz)->format('H:i'),
                    $conflict->ends_at->setTimezone($tz)->format('H:i'),
                    $tzAbbr,
                    $conflict->area_name,
                ),
            ]);
        }

        /** @var SerambiBooking $booking */
        $booking = $outcome['booking'];

        $this->audit->record('serambi_booking.created', $mosque->id, $user, target: $booking, after: $booking->only([
            'booking_code', 'event_name', 'booking_date', 'display_from_date', 'area_name', 'status',
        ]));
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.serambi-bookings.index')->with('status', __('masjid.messages.saved'));
    }

    public function update(Request $request, SerambiBooking $serambiBooking): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($serambiBooking->mosque_id === $mosque->id, 404);

        $validated = $this->validateBooking($request);
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $tzAbbr = MosqueTimezone::abbreviation($tz);

        $startsAt = MosqueTimezone::localDateTimeToUtc($validated['booking_date'], $validated['start_time'], $tz);
        $endsAt = MosqueTimezone::localDateTimeToUtc($validated['booking_date'], $validated['end_time'], $tz);
        $areaName = SerambiBooking::normalizeAreaName($validated['area_name']);
        $statusValue = $validated['status'] ?? $serambiBooking->status->value;

        $displayFromDate = ! empty($validated['display_from_date'])
            ? $validated['display_from_date']
            : $validated['booking_date'];

        $before = $serambiBooking->only(['event_name', 'booking_date', 'display_from_date', 'area_name', 'status', 'show_on_tv']);

        /** @var ?SerambiBooking $conflict */
        $conflict = DB::transaction(function () use (
            $mosque,
            $user,
            $serambiBooking,
            $validated,
            $areaName,
            $startsAt,
            $endsAt,
            $statusValue,
            $displayFromDate,
            $request
        ): ?SerambiBooking {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

            if ($statusValue === SerambiBookingStatus::Approved->value) {
                $existingConflict = SerambiBooking::findConflictingBooking(
                    $mosque->id,
                    $validated['booking_date'],
                    $areaName,
                    $startsAt,
                    $endsAt,
                    $serambiBooking->id,
                );

                if ($existingConflict !== null) {
                    return $existingConflict;
                }
            }

            $statusChanged = $statusValue !== $serambiBooking->status->value;
            $updates = [
                'event_name' => trim(strip_tags($validated['event_name'])),
                'category' => $validated['category'],
                'organizer_name' => trim(strip_tags($validated['organizer_name'])),
                'contact_name' => trim(strip_tags($validated['contact_name'])),
                'contact_phone' => trim(strip_tags($validated['contact_phone'])),
                'area_name' => $areaName,
                'booking_date' => $validated['booking_date'],
                'display_from_date' => $displayFromDate,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'estimated_participants' => $validated['estimated_participants'] ?? null,
                'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim(strip_tags((string) $validated['notes'])) : null,
                'status' => $statusValue,
                'show_on_tv' => $request->has('show_on_tv') ? $request->boolean('show_on_tv') : $serambiBooking->show_on_tv,
                'updated_by' => $user->id,
            ];

            if ($statusChanged && in_array($statusValue, [SerambiBookingStatus::Approved->value, SerambiBookingStatus::Rejected->value], true)) {
                $updates['reviewed_by'] = $user->id;
                $updates['reviewed_at'] = now()->utc();
            }

            $serambiBooking->update($updates);

            return null;
        });

        if ($conflict !== null) {
            return back()->withInput()->withErrors([
                'start_time' => sprintf(
                    'Jadwal bentrok dengan "%s" (%s – %s %s) di %s.',
                    $conflict->event_name,
                    $conflict->starts_at->setTimezone($tz)->format('H:i'),
                    $conflict->ends_at->setTimezone($tz)->format('H:i'),
                    $tzAbbr,
                    $conflict->area_name,
                ),
            ]);
        }

        $this->audit->record('serambi_booking.updated', $mosque->id, $user, target: $serambiBooking, before: $before, after: $serambiBooking->only([
            'event_name', 'booking_date', 'display_from_date', 'area_name', 'status', 'show_on_tv',
        ]));
        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.serambi-bookings.index')->with('status', __('masjid.messages.saved'));
    }

    public function approve(Request $request, SerambiBooking $serambiBooking): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($serambiBooking->mosque_id === $mosque->id, 404);

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $tzAbbr = MosqueTimezone::abbreviation($tz);

        /** @var ?SerambiBooking $conflict */
        $conflict = DB::transaction(function () use ($mosque, $user, $serambiBooking): ?SerambiBooking {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

            $existingConflict = SerambiBooking::findConflictingBooking(
                $mosque->id,
                $serambiBooking->booking_date->format('Y-m-d'),
                $serambiBooking->area_name,
                $serambiBooking->starts_at,
                $serambiBooking->ends_at,
                $serambiBooking->id,
            );

            if ($existingConflict !== null) {
                return $existingConflict;
            }

            $serambiBooking->update([
                'status' => SerambiBookingStatus::Approved,
                'show_on_tv' => true,
                'reviewed_by' => $user->id,
                'reviewed_at' => now()->utc(),
                'updated_by' => $user->id,
            ]);

            return null;
        });

        if ($conflict !== null) {
            return back()->with('error', sprintf(
                'Tidak dapat menyetujui karena bentrok dengan "%s" (%s – %s %s) di %s.',
                $conflict->event_name,
                $conflict->starts_at->setTimezone($tz)->format('H:i'),
                $conflict->ends_at->setTimezone($tz)->format('H:i'),
                $tzAbbr,
                $conflict->area_name,
            ));
        }

        $this->audit->record('serambi_booking.approved', $mosque->id, $user, target: $serambiBooking, after: ['booking_code' => $serambiBooking->booking_code]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Booking serambi disetujui dan siap tayang sesuai tanggal tampil TV.');
    }

    public function reject(Request $request, SerambiBooking $serambiBooking): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($serambiBooking->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $serambiBooking->update([
            'status' => SerambiBookingStatus::Rejected,
            'show_on_tv' => false,
            'reviewed_by' => $user->id,
            'reviewed_at' => now()->utc(),
            'review_note' => isset($validated['review_note']) && trim($validated['review_note']) !== ''
                ? trim(strip_tags($validated['review_note']))
                : null,
            'updated_by' => $user->id,
        ]);

        $this->audit->record('serambi_booking.rejected', $mosque->id, $user, target: $serambiBooking, after: ['booking_code' => $serambiBooking->booking_code]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Booking serambi ditolak / dibatalkan dan ditarik dari layar TV.');
    }

    public function toggleTv(Request $request, SerambiBooking $serambiBooking): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($serambiBooking->mosque_id === $mosque->id, 404);

        if ($serambiBooking->status !== SerambiBookingStatus::Approved) {
            return back()->with('error', 'Hanya booking berstatus Disetujui yang dapat ditampilkan pada layar TV.');
        }

        $next = ! $serambiBooking->show_on_tv;
        $serambiBooking->update([
            'show_on_tv' => $next,
            'updated_by' => $user->id,
        ]);

        $this->audit->record('serambi_booking.tv_toggled', $mosque->id, $user, target: $serambiBooking, after: ['show_on_tv' => $next]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', $next ? 'Jadwal booking ditampilkan kembali di layar TV.' : 'Jadwal booking disembunyikan dari layar TV.');
    }

    public function destroy(Request $request, SerambiBooking $serambiBooking): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($serambiBooking->mosque_id === $mosque->id, 404);

        $before = $serambiBooking->only(['booking_code', 'event_name', 'booking_date']);
        $id = $serambiBooking->id;
        $serambiBooking->delete();

        $this->audit->record('serambi_booking.deleted', $mosque->id, $user, target: SerambiBooking::class, targetId: $id, before: $before);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Booking serambi berhasil dihapus.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $publicEnabled = $request->boolean('serambi_public_booking_enabled');
        $autoApprove = $request->boolean('serambi_auto_approve_public');

        $result = DisplaySetting::mutateLocked($mosque, $user, static function (array $current) use ($publicEnabled, $autoApprove): array {
            $current['serambi_public_booking_enabled'] = $publicEnabled;
            $current['serambi_auto_approve_public'] = $autoApprove;

            return $current;
        });

        $this->audit->record('serambi_booking.settings_updated', $mosque->id, $user, target: $result['setting'], after: [
            'serambi_public_booking_enabled' => $publicEnabled,
            'serambi_auto_approve_public' => $autoApprove,
        ]);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Pengaturan form booking publik serambi berhasil disimpan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBooking(Request $request): array
    {
        return $request->validate([
            'event_name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_column(SerambiBookingCategory::cases(), 'value'))],
            'organizer_name' => ['required', 'string', 'max:160'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'min:8', 'max:32', 'regex:/^[0-9+\-\s()]+$/'],
            'area_name' => ['required', 'string', 'max:120'],
            'booking_date' => ['required', 'date_format:Y-m-d'],
            'display_from_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:booking_date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'estimated_participants' => ['nullable', 'integer', 'between:1,2000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', Rule::in(array_column(SerambiBookingStatus::cases(), 'value'))],
            'show_on_tv' => ['nullable', 'boolean'],
        ]);
    }
}

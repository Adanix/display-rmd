<?php

namespace App\Http\Controllers;

use App\Enums\SerambiBookingCategory;
use App\Enums\SerambiBookingStatus;
use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\SerambiBooking;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Support\MosqueTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicSerambiBookingController extends Controller
{
    public function __construct(
        private readonly DisplaySnapshotService $snapshotService,
        private readonly AuditLogService $audit,
    ) {}

    public function create(): View
    {
        $mosque = $this->activeMosque();
        abort_if($mosque === null, 404);

        $settings = DisplaySetting::normalizeSettings($mosque->displaySetting?->settings ?? []);
        $publicEnabled = (bool) ($settings['serambi_public_booking_enabled'] ?? true);
        $autoApprove = (bool) ($settings['serambi_auto_approve_public'] ?? false);
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');

        $upcomingBooked = SerambiBooking::query()
            ->forMosque($mosque->id)
            ->where('status', SerambiBookingStatus::Approved->value)
            ->where('ends_at', '>', now()->utc())
            ->orderBy('starts_at')
            ->limit(15)
            ->get();

        return view('public.serambi-booking', [
            'mosque' => $mosque,
            'publicEnabled' => $publicEnabled,
            'autoApprove' => $autoApprove,
            'tz' => $tz,
            'tzAbbr' => MosqueTimezone::abbreviation($tz),
            'todayLocal' => CarbonImmutable::now($tz)->format('Y-m-d'),
            'maxBookingDate' => CarbonImmutable::now($tz)->addDays(180)->format('Y-m-d'),
            'categories' => SerambiBookingCategory::cases(),
            'areas' => SerambiBooking::DEFAULT_AREAS,
            'upcomingBooked' => $upcomingBooked,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $mosque = $this->activeMosque();
        abort_if($mosque === null, 404);

        $settings = DisplaySetting::normalizeSettings($mosque->displaySetting?->settings ?? []);
        if (! (bool) ($settings['serambi_public_booking_enabled'] ?? true)) {
            return back()->with('error', 'Formulir booking serambi publik sedang ditutup sementara oleh takmir masjid.');
        }

        // Silent honeypot protection against automated form spam
        if (trim((string) $request->input('website', '')) !== '') {
            return redirect()->route('serambi-booking.create')->with('status', 'Permohonan booking diterima.');
        }

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $tzAbbr = MosqueTimezone::abbreviation($tz);
        $todayLocal = CarbonImmutable::now($tz)->format('Y-m-d');
        $maxBookingDate = CarbonImmutable::now($tz)->addDays(180)->format('Y-m-d');

        $validated = $request->validate([
            'event_name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_column(SerambiBookingCategory::cases(), 'value'))],
            'organizer_name' => ['required', 'string', 'max:160'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'min:8', 'max:32', 'regex:/^[0-9+\-\s()]+$/'],
            'area_name' => ['required', 'string', 'max:120'],
            'booking_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$todayLocal, 'before_or_equal:'.$maxBookingDate],
            'display_from_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$todayLocal, 'before_or_equal:booking_date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'estimated_participants' => ['nullable', 'integer', 'between:1,2000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'confirm_reviewed' => ['accepted'],
            'confirm_definite' => ['accepted'],
        ], [
            'contact_phone.regex' => 'Nomor HP/WA hanya boleh berisi angka, spasi, tanda +, atau tanda -.',
            'confirm_reviewed.accepted' => 'Mohon centang pernyataan bahwa Anda telah membaca ulang dan memeriksa kebenaran data booking.',
            'confirm_definite.accepted' => 'Mohon centang pernyataan bahwa kegiatan sudah pasti (fix) menggunakan Serambi Masjid pada jadwal tersebut.',
            'display_from_date.after_or_equal' => 'Tanggal mulai tampil di TV tidak boleh lebih awal dari hari ini.',
            'display_from_date.before_or_equal' => 'Tanggal mulai tampil di TV tidak boleh lebih lambat dari tanggal acara.',
        ]);

        $startsAt = MosqueTimezone::localDateTimeToUtc($validated['booking_date'], $validated['start_time'], $tz);
        $endsAt = MosqueTimezone::localDateTimeToUtc($validated['booking_date'], $validated['end_time'], $tz);

        if ($endsAt->lte(now()->utc())) {
            return back()->withInput()->withErrors([
                'end_time' => 'Jam selesai kegiatan harus lebih lambat dari waktu saat ini.',
            ]);
        }

        $areaName = SerambiBooking::normalizeAreaName($validated['area_name']);
        $autoApprove = (bool) ($settings['serambi_auto_approve_public'] ?? false);
        $displayFromDate = ! empty($validated['display_from_date'])
            ? $validated['display_from_date']
            : $validated['booking_date'];

        /** @var array{conflict: ?SerambiBooking, booking: ?SerambiBooking} $outcome */
        $outcome = DB::transaction(function () use (
            $mosque,
            $validated,
            $areaName,
            $startsAt,
            $endsAt,
            $tz,
            $autoApprove,
            $displayFromDate,
            $request
        ): array {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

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
                'status' => $autoApprove ? SerambiBookingStatus::Approved : SerambiBookingStatus::Pending,
                'show_on_tv' => true,
                'submitted_via' => 'public_form',
                'submitted_ip' => $request->ip(),
                'reviewed_at' => $autoApprove ? now()->utc() : null,
            ]);

            return ['conflict' => null, 'booking' => $booking];
        });

        if ($outcome['conflict'] !== null) {
            $conflict = $outcome['conflict'];

            return back()->withInput()->withErrors([
                'start_time' => sprintf(
                    'Maaf, %s pada tanggal tersebut pukul %s – %s %s sudah dibooking untuk "%s" (CP: %s %s). Silakan pilih jam atau area lain.',
                    $conflict->area_name,
                    $conflict->starts_at->setTimezone($tz)->format('H:i'),
                    $conflict->ends_at->setTimezone($tz)->format('H:i'),
                    $tzAbbr,
                    $conflict->event_name,
                    $conflict->contact_name,
                    $conflict->contact_phone,
                ),
            ]);
        }

        /** @var SerambiBooking $booking */
        $booking = $outcome['booking'];

        $this->audit->record(
            action: 'serambi_booking.public_submitted',
            mosqueId: $mosque->id,
            target: $booking,
            after: [
                'booking_code' => $booking->booking_code,
                'event_name' => $booking->event_name,
                'booking_date' => $validated['booking_date'],
                'display_from_date' => $displayFromDate,
                'status' => $booking->status->value,
            ],
            request: $request,
        );

        if ($autoApprove) {
            $this->snapshotService->publish($mosque);
        }

        return redirect()->route('serambi-booking.confirmation', ['bookingCode' => $booking->booking_code]);
    }

    public function confirmation(string $bookingCode): View
    {
        $mosque = $this->activeMosque();
        abort_if($mosque === null, 404);

        $booking = SerambiBooking::query()
            ->forMosque($mosque->id)
            ->where('booking_code', strtoupper(trim($bookingCode)))
            ->firstOrFail();

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');

        return view('public.serambi-booking-confirmation', [
            'mosque' => $mosque,
            'booking' => $booking,
            'tz' => $tz,
            'tzAbbr' => MosqueTimezone::abbreviation($tz),
        ]);
    }

    private function activeMosque(): ?Mosque
    {
        return Mosque::query()->where('is_active', true)->orderBy('created_at')->first();
    }
}

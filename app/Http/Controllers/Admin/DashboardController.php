<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Enums\SerambiBookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\DisplaySnapshot;
use App\Models\DonationInstruction;
use App\Models\Event;
use App\Models\FinanceReport;
use App\Models\FridaySchedule;
use App\Models\KultumSchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\PrayerSchedule;
use App\Models\SerambiBooking;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Health\SystemHealthService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DisplaySnapshotService $snapshotService,
        private readonly SystemHealthService $healthService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $health = $this->healthService->report($mosque);
        $livePayload = $this->snapshotService->currentLivePayload($mosque);

        $latestSnapshot = DisplaySnapshot::query()
            ->forMosque($mosque->id)
            ->where('is_current', true)
            ->first();

        $tz = $mosque->prayerRule?->timezone ?: $mosque->timezone;
        $nowLocal = CarbonImmutable::now($tz);
        $todayStr = $nowLocal->format('Y-m-d');

        $upcomingEventsCount = Event::query()
            ->forMosque($mosque->id)
            ->whereHas('contentItem', fn ($q) => $q->where('status', ContentStatus::Published->value))
            ->whereBetween('starts_at', [now()->utc(), now()->utc()->addDays(7)])
            ->count();

        $thisFriday = $nowLocal->dayOfWeekIso === 5
            ? $nowLocal
            : $nowLocal->next(CarbonImmutable::FRIDAY);

        $fridaySchedule = FridaySchedule::query()
            ->forMosque($mosque->id)
            ->whereDate('friday_date', $thisFriday->format('Y-m-d'))
            ->first();

        $canViewFinance = $user->hasPermission('finance.view_aggregate', $mosque->id)
            || $user->hasPermission('finance.report', $mosque->id);

        $latestFinanceReport = $canViewFinance
            ? FinanceReport::query()
                ->forMosque($mosque->id)
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->first()
            : null;

        $contentWarnings = [];
        $pendingMedia = MediaAsset::query()->forMosque($mosque->id)->where('status', 'pending_approval')->count();
        if ($pendingMedia > 0) {
            $contentWarnings[] = [
                'message' => "{$pendingMedia} media menunggu persetujuan sebelum tampil di TV.",
                'route' => route('admin.media.index'),
            ];
        }

        $expiredDonations = DonationInstruction::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now()->utc())
            ->count();
        if ($expiredDonations > 0) {
            $contentWarnings[] = [
                'message' => "{$expiredDonations} instruksi QRIS/donasi telah melewati masa berlaku.",
                'route' => route('admin.finance.donation-instructions.index'),
            ];
        }

        $todaySchedule = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->whereDate('local_date', $todayStr)
            ->currentVerified()
            ->first();

        $upcomingKultumCount = KultumSchedule::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereDate('schedule_date', '>=', $todayStr)
            ->count();

        $activeAnnouncementsCount = Announcement::query()
            ->forMosque($mosque->id)
            ->whereHas('contentItem', fn ($q) => $q->where('status', ContentStatus::Published->value))
            ->count();

        $activePostersCount = MediaAsset::query()
            ->forMosque($mosque->id)
            ->where('status', 'approved')
            ->where('show_in_gallery', true)
            ->count();

        $upcomingSerambiCount = SerambiBooking::query()
            ->forMosque($mosque->id)
            ->whereIn('status', [SerambiBookingStatus::Approved->value, SerambiBookingStatus::Pending->value])
            ->whereDate('booking_date', '>=', $todayStr)
            ->count();

        $pendingSerambiCount = SerambiBooking::query()
            ->forMosque($mosque->id)
            ->where('status', SerambiBookingStatus::Pending->value)
            ->whereDate('booking_date', '>=', $todayStr)
            ->count();

        $upcomingPhbiCount = PhbiEvent::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->where('countdown_enabled', true)
            ->whereDate('event_date', '>=', $todayStr)
            ->count();

        $displaySettings = $livePayload['display_settings'] ?? [];
        $quickStats = [
            'active_slides_count' => count($livePayload['playlist'] ?? []),
            'active_theme' => (string) ($displaySettings['theme'] ?? 'navy'),
            'active_time_mode' => (string) ($displaySettings['time_mode'] ?? (($displaySettings['auto_night_mode'] ?? true) ? 'auto' : 'day')),
            'playlist_paused' => (bool) ($displaySettings['playlist_paused'] ?? false),
            'upcoming_kultum_count' => $upcomingKultumCount,
            'active_announcements_count' => $activeAnnouncementsCount,
            'active_posters_count' => $activePostersCount,
            'pending_media_count' => $pendingMedia,
            'upcoming_serambi_count' => $upcomingSerambiCount,
            'pending_serambi_count' => $pendingSerambiCount,
            'upcoming_phbi_count' => $upcomingPhbiCount,
        ];

        return view('admin.dashboard', [
            'health' => $health,
            'livePayload' => $livePayload,
            'latestSnapshot' => $latestSnapshot,
            'todaySchedule' => $todaySchedule,
            'upcomingEventsCount' => $upcomingEventsCount,
            'thisFridayDate' => $thisFriday,
            'fridaySchedule' => $fridaySchedule,
            'canViewFinance' => $canViewFinance,
            'latestFinanceReport' => $latestFinanceReport,
            'contentWarnings' => $contentWarnings,
            'quickStats' => $quickStats,
        ]);
    }
}

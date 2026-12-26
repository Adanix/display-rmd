<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Enums\SerambiBookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\DisplaySnapshot;
use App\Models\DonationInstruction;
use App\Models\EducationItem;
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
use App\Support\AdminNavigation;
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

        $can = static fn (string $perm): bool => $user->hasPermission($perm, $mosque->id);
        $canContentArea = $can('content.view') || $can('content.draft') || $can('education.manage');
        $canViewFinance = $can('finance.view_aggregate') || $can('finance.report');
        $canManageFinanceOrDonation = $can('finance.manage') || $can('donation.manage') || $can('donation.approve');
        $canViewTvArea = $can('display.view') || $can('display.manage') || $can('device.view') || $can('device.manage');
        $canViewHealthIssues = $can('display.view') || $can('prayer.view') || $can('system.health');

        $sections = [
            'tv' => $canViewTvArea,
            'worship' => $can('prayer.view') || $can('prayer.manage') || $can('content.manage'),
            'content' => $canContentArea,
            'programs' => $can('content.manage') || $can('program.view') || $can('program.manage'),
            'finance' => $canViewFinance || $canManageFinanceOrDonation || ($can('media.manage') && ! $canContentArea),
            'system' => $can('mosque.view') || $can('mosque.manage') || $can('user.manage') || $can('system.manage') || $can('system.health') || $can('audit.view'),
        ];

        $health = ($canViewTvArea || $canViewHealthIssues)
            ? $this->healthService->report($mosque)
            : [
                'issues' => [],
                'devices' => ['online' => 0, 'degraded' => 0, 'offline' => 0, 'revoked' => 0],
                'khgt' => ['last_success_at' => null],
            ];

        if (! $canViewHealthIssues) {
            $health['issues'] = [];
        }

        $livePayload = $canViewTvArea ? $this->snapshotService->currentLivePayload($mosque) : [];
        $latestSnapshot = $canViewTvArea
            ? DisplaySnapshot::query()
                ->forMosque($mosque->id)
                ->where('is_current', true)
                ->first()
            : null;

        $tz = $mosque->prayerRule?->timezone ?: $mosque->timezone;
        $nowLocal = CarbonImmutable::now($tz);
        $todayStr = $nowLocal->format('Y-m-d');

        $thisFriday = $nowLocal->dayOfWeekIso === 5
            ? $nowLocal
            : $nowLocal->next(CarbonImmutable::FRIDAY);

        $fridaySchedule = $can('content.manage')
            ? FridaySchedule::query()
                ->forMosque($mosque->id)
                ->whereDate('friday_date', $thisFriday->format('Y-m-d'))
                ->first()
            : null;

        $upcomingKultumCount = $can('content.manage')
            ? KultumSchedule::query()
                ->forMosque($mosque->id)
                ->where('status', 'published')
                ->whereDate('schedule_date', '>=', $todayStr)
                ->count()
            : 0;

        $upcomingPhbiCount = $can('content.manage')
            ? PhbiEvent::query()
                ->forMosque($mosque->id)
                ->where('status', 'published')
                ->where('countdown_enabled', true)
                ->whereDate('event_date', '>=', $todayStr)
                ->count()
            : 0;

        $todaySchedule = ($can('prayer.view') || $can('prayer.manage'))
            ? PrayerSchedule::query()
                ->forMosque($mosque->id)
                ->whereDate('local_date', $todayStr)
                ->currentVerified()
                ->first()
            : null;

        $upcomingEventsCount = $canContentArea
            ? Event::query()
                ->forMosque($mosque->id)
                ->whereHas('contentItem', fn ($q) => $q->where('status', ContentStatus::Published->value))
                ->whereBetween('starts_at', [now()->utc(), now()->utc()->addDays(7)])
                ->count()
            : 0;

        $activeAnnouncementsCount = $canContentArea
            ? Announcement::query()
                ->forMosque($mosque->id)
                ->whereHas('contentItem', fn ($q) => $q->where('status', ContentStatus::Published->value))
                ->count()
            : 0;

        $educationCount = ($can('education.manage') || $can('content.view'))
            ? EducationItem::query()->forMosque($mosque->id)->count()
            : 0;

        $pendingMedia = $can('media.manage')
            ? MediaAsset::query()->forMosque($mosque->id)->where('status', 'pending_approval')->count()
            : 0;

        $activePostersCount = ($can('media.manage') && $canContentArea)
            ? MediaAsset::query()
                ->forMosque($mosque->id)
                ->where('status', 'approved')
                ->where('show_in_gallery', true)
                ->count()
            : 0;

        $financeMediaCount = ($can('media.manage') && ! $canContentArea)
            ? MediaAsset::query()
                ->forMosque($mosque->id)
                ->whereIn('kind', ['receipt', 'qris'])
                ->count()
            : 0;

        $upcomingSerambiCount = $can('content.manage')
            ? SerambiBooking::query()
                ->forMosque($mosque->id)
                ->whereIn('status', [SerambiBookingStatus::Approved->value, SerambiBookingStatus::Pending->value])
                ->whereDate('booking_date', '>=', $todayStr)
                ->count()
            : 0;

        $pendingSerambiCount = $can('content.manage')
            ? SerambiBooking::query()
                ->forMosque($mosque->id)
                ->where('status', SerambiBookingStatus::Pending->value)
                ->whereDate('booking_date', '>=', $todayStr)
                ->count()
            : 0;

        $latestFinanceReport = $canViewFinance
            ? FinanceReport::query()
                ->forMosque($mosque->id)
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->first()
            : null;

        $donationCount = ($canViewFinance || $can('donation.manage') || $can('donation.approve'))
            ? DonationInstruction::query()->forMosque($mosque->id)->count()
            : 0;

        $expiredDonations = ($can('donation.manage') || $can('donation.approve') || $can('finance.manage'))
            ? DonationInstruction::query()
                ->forMosque($mosque->id)
                ->where('status', 'published')
                ->whereNotNull('ends_at')
                ->where('ends_at', '<=', now()->utc())
                ->count()
            : 0;

        $usersCount = $can('user.manage')
            ? User::query()->whereHas('mosques', fn ($q) => $q->where('mosques.id', $mosque->id))->count()
            : 0;

        $contentWarnings = [];
        if ($pendingMedia > 0 && ($can('media.approve') || $can('content.draft'))) {
            $contentWarnings[] = [
                'message' => "{$pendingMedia} media menunggu persetujuan sebelum tampil di TV.",
                'route' => route('admin.media.index'),
            ];
        }

        if ($expiredDonations > 0 && ($can('donation.manage') || $can('donation.approve') || $can('finance.manage'))) {
            $contentWarnings[] = [
                'message' => "{$expiredDonations} instruksi QRIS/donasi telah melewati masa berlaku.",
                'route' => route('admin.finance.donation-instructions.index'),
            ];
        }

        $displaySettings = $livePayload['display_settings'] ?? [];
        $quickStats = [
            'active_slides_count' => count($livePayload['playlist'] ?? []),
            'active_theme' => (string) ($displaySettings['theme'] ?? 'navy'),
            'active_time_mode' => (string) ($displaySettings['time_mode'] ?? (($displaySettings['auto_night_mode'] ?? true) ? 'auto' : 'day')),
            'playlist_paused' => (bool) ($displaySettings['playlist_paused'] ?? false),
            'upcoming_kultum_count' => $upcomingKultumCount,
            'active_announcements_count' => $activeAnnouncementsCount,
            'education_count' => $educationCount,
            'active_posters_count' => $activePostersCount,
            'pending_media_count' => $pendingMedia,
            'finance_media_count' => $financeMediaCount,
            'upcoming_serambi_count' => $upcomingSerambiCount,
            'pending_serambi_count' => $pendingSerambiCount,
            'upcoming_phbi_count' => $upcomingPhbiCount,
            'donation_count' => $donationCount,
            'users_count' => $usersCount,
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
            'canContentArea' => $canContentArea,
            'latestFinanceReport' => $latestFinanceReport,
            'contentWarnings' => $contentWarnings,
            'quickStats' => $quickStats,
            'sections' => $sections,
            'roleLabels' => AdminNavigation::roleLabelsFor($user, $mosque->id),
        ]);
    }
}

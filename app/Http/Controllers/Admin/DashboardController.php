<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\DisplaySnapshot;
use App\Models\DonationInstruction;
use App\Models\Event;
use App\Models\FinanceReport;
use App\Models\FridaySchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PrayerSchedule;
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
            ->whereDate('local_date', $nowLocal->format('Y-m-d'))
            ->currentVerified()
            ->first();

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
        ]);
    }
}

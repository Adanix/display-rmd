<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FinanceReport;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class FinanceReportController extends Controller
{
    public function __construct(
        private readonly FinanceReportService $reportService,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $canManageReports = $user->hasPermission('finance.report', $mosque->id);

        $reportsQuery = FinanceReport::query()
            ->forMosque($mosque->id)
            ->with(['fundAccount', 'generator', 'approver'])
            ->orderByDesc('created_at');

        if (! $canManageReports) {
            $reportsQuery->where('status', 'published');
        }

        $accounts = FundAccount::query()->forMosque($mosque->id)->orderBy('name')->get();

        return view('admin.finance.reports', [
            'reports' => $reportsQuery->paginate(15)->withQueryString(),
            'accounts' => $accounts,
            'canManageReports' => $canManageReports,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('finance.report', $mosque->id), 403);

        $validated = $request->validate([
            'fund_account_id' => ['nullable', Rule::exists('fund_accounts', 'id')->where('mosque_id', $mosque->id)],
            'period_type' => ['required', 'in:weekly,monthly,custom'],
            'period_label' => ['required', 'string', 'max:120'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
        ]);

        $account = isset($validated['fund_account_id']) && $validated['fund_account_id'] !== ''
            ? FundAccount::query()->forMosque($mosque->id)->findOrFail($validated['fund_account_id'])
            : null;
        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');

        try {
            $this->reportService->generateReport(
                mosque: $mosque,
                account: $account,
                periodType: $validated['period_type'],
                periodLabel: trim($validated['period_label']),
                periodStart: CarbonImmutable::createFromFormat('!Y-m-d', $validated['period_start'], $tz),
                periodEnd: CarbonImmutable::createFromFormat('!Y-m-d', $validated['period_end'], $tz),
                actor: $user,
            );

            return back()->with('status', 'Laporan berhasil dihitung dari buku kas diposting. Tinjau lalu setujui untuk tampil di TV.');
        } catch (InvalidArgumentException|ConflictHttpException $e) {
            return back()->withInput()->withErrors(['period_end' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['period_end' => 'Gagal menyusun laporan keuangan. Silakan coba kembali.']);
        }
    }

    public function publish(Request $request, FinanceReport $report): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($report->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('finance.report', $mosque->id), 403);

        if ($report->status !== 'published') {
            Gate::authorize('approve', $report);
        }

        try {
            $this->reportService->approveAndPublish($report, $user);
            $this->snapshotService->publish($mosque, $user);

            return back()->with('status', __('masjid.messages.published_live'));
        } catch (ConflictHttpException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(Request $request, FinanceReport $report): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($report->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('finance.report', $mosque->id), 403);

        if ($report->status !== 'published') {
            Gate::authorize('delete', $report);
        }

        $deleted = DB::transaction(function () use ($report, $mosque, $user): bool {
            /** @var FinanceReport $locked */
            $locked = FinanceReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'published') {
                return false;
            }

            $before = $locked->only(['period_label', 'period_start', 'period_end', 'closing_balance', 'version']);
            $id = $locked->id;
            $locked->delete();

            $this->audit->record(
                action: 'finance.report_deleted',
                mosqueId: $mosque->id,
                actorUser: $user,
                target: FinanceReport::class,
                targetId: $id,
                before: $before,
            );

            return true;
        });

        if (! $deleted) {
            return back()->with('error', 'Laporan yang sudah dipublikasikan tidak dapat dihapus demi integritas audit.');
        }

        return back()->with('status', __('masjid.messages.saved'));
    }
}

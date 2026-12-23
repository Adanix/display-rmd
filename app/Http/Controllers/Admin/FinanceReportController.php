<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FinanceReport;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class FinanceReportController extends Controller
{
    public function __construct(
        private readonly FinanceReportService $reportService,
        private readonly DisplaySnapshotService $snapshotService,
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
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
        ]);

        $account = isset($validated['fund_account_id']) && $validated['fund_account_id'] !== ''
            ? FundAccount::query()->forMosque($mosque->id)->findOrFail($validated['fund_account_id'])
            : null;

        try {
            $this->reportService->generateReport(
                mosque: $mosque,
                account: $account,
                periodType: $validated['period_type'],
                periodLabel: trim($validated['period_label']),
                periodStart: CarbonImmutable::parse($validated['period_start']),
                periodEnd: CarbonImmutable::parse($validated['period_end']),
                actor: $user,
            );

            return back()->with('status', 'Laporan berhasil dihitung dari buku kas diposting. Tinjau lalu setujui untuk tampil di TV.');
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['period_end' => $e->getMessage()]);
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

        $this->reportService->approveAndPublish($report, $user);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.published_live'));
    }

    public function destroy(Request $request, FinanceReport $report): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($report->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('finance.report', $mosque->id), 403);

        if ($report->status === 'published') {
            return back()->with('error', 'Laporan yang sudah dipublikasikan tidak dapat dihapus demi integritas audit.');
        }

        $report->delete();

        return back()->with('status', __('masjid.messages.saved'));
    }
}

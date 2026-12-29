<?php

namespace App\Services\Finance;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Models\FinanceEntry;
use App\Models\FinanceReport;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\IdrFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class FinanceReportService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function generateReport(
        Mosque $mosque,
        ?FundAccount $account,
        string $periodType,
        string $periodLabel,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        User $actor,
    ): FinanceReport {
        if ($account !== null && $account->mosque_id !== $mosque->id) {
            throw new InvalidArgumentException('Rekening dana tidak termasuk dalam masjid ini.');
        }

        $tz = $mosque->prayerRule?->timezone ?: ($mosque->timezone ?: 'Asia/Jakarta');
        $startDateStr = $periodStart->format('Y-m-d');
        $endDateStr = $periodEnd->format('Y-m-d');
        $localStart = CarbonImmutable::createFromFormat('!Y-m-d', $startDateStr, $tz);
        $localEnd = CarbonImmutable::createFromFormat('!Y-m-d', $endDateStr, $tz);

        if ($localStart === false || $localEnd === false) {
            throw new InvalidArgumentException('Format tanggal periode laporan tidak valid.');
        }

        if ($localEnd->lt($localStart)) {
            throw new InvalidArgumentException(__('masjid.messages.end_after_start'));
        }

        if ($localStart->diffInDays($localEnd) > 366) {
            throw new InvalidArgumentException('Rentang laporan maksimal 366 hari.');
        }

        $rangeStartUtc = $localStart->startOfDay()->utc();
        $rangeEndUtc = $localEnd->endOfDay()->utc();

        return DB::transaction(function () use (
            $mosque,
            $account,
            $periodType,
            $periodLabel,
            $startDateStr,
            $endDateStr,
            $rangeStartUtc,
            $rangeEndUtc,
            $actor
        ): FinanceReport {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

            $accounts = $account !== null
                ? collect([$account])
                : FundAccount::query()->forMosque($mosque->id)->orderBy('name')->get();

            $openingTotal = '0.00';
            $incomeTotal = '0.00';
            $expenseTotal = '0.00';
            $accountSummaries = [];

            foreach ($accounts as $acc) {
                $summary = $this->calculateAccountPeriod($mosque->id, $acc, $rangeStartUtc, $rangeEndUtc);
                $openingTotal = bcadd($openingTotal, $summary['opening_balance'], 2);
                $incomeTotal = bcadd($incomeTotal, $summary['total_income'], 2);
                $expenseTotal = bcadd($expenseTotal, $summary['total_expense'], 2);
                $accountSummaries[] = $summary;
            }

            $closingTotal = bcsub(bcadd($openingTotal, $incomeTotal, 2), $expenseTotal, 2);

            $snapshot = [
                'period_type' => $periodType,
                'period_label' => $periodLabel,
                'period_start' => $startDateStr,
                'period_end' => $endDateStr,
                'generated_at' => now()->utc()->toIso8601String(),
                'currency' => 'IDR',
                'opening_balance' => $openingTotal,
                'total_income' => $incomeTotal,
                'total_expense' => $expenseTotal,
                'closing_balance' => $closingTotal,
                'formatted' => [
                    'opening_balance' => IdrFormatter::format($openingTotal),
                    'total_income' => IdrFormatter::format($incomeTotal),
                    'total_expense' => IdrFormatter::format($expenseTotal),
                    'closing_balance' => IdrFormatter::format($closingTotal),
                ],
                'accounts' => $accountSummaries,
            ];

            $maxVersion = (int) FinanceReport::query()
                ->forMosque($mosque->id)
                ->when(
                    $account !== null,
                    fn ($q) => $q->where('fund_account_id', $account->id),
                    fn ($q) => $q->whereNull('fund_account_id')
                )
                ->whereDate('period_start', $startDateStr)
                ->whereDate('period_end', $endDateStr)
                ->max('version');

            $report = FinanceReport::query()->create([
                'mosque_id' => $mosque->id,
                'fund_account_id' => $account?->id,
                'period_type' => $periodType,
                'period_label' => $periodLabel,
                'period_start' => $startDateStr,
                'period_end' => $endDateStr,
                'opening_balance' => $openingTotal,
                'total_income' => $incomeTotal,
                'total_expense' => $expenseTotal,
                'closing_balance' => $closingTotal,
                'snapshot' => $snapshot,
                'status' => 'draft',
                'generated_by' => $actor->id,
                'version' => $maxVersion + 1,
            ]);

            $this->audit->record(
                action: 'finance.report_generated',
                mosqueId: $mosque->id,
                actorUser: $actor,
                target: $report,
                after: [
                    'period_label' => $periodLabel,
                    'opening_balance' => $openingTotal,
                    'total_income' => $incomeTotal,
                    'total_expense' => $expenseTotal,
                    'closing_balance' => $closingTotal,
                    'version' => $report->version,
                ],
            );

            return $report;
        });
    }

    public function approveAndPublish(FinanceReport $report, User $approver): FinanceReport
    {
        return DB::transaction(function () use ($report, $approver): FinanceReport {
            /** @var FinanceReport $locked */
            $locked = FinanceReport::query()
                ->where('id', $report->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'published') {
                throw new ConflictHttpException('Laporan keuangan ini sudah dipublikasikan dan tidak dapat disetujui ulang.');
            }

            $locked->update([
                'status' => 'published',
                'approved_by' => $approver->id,
                'approved_at' => now()->utc(),
                'published_at' => now()->utc(),
            ]);

            $this->audit->record(
                action: 'finance.report_published',
                mosqueId: $locked->mosque_id,
                actorUser: $approver,
                target: $locked,
                after: [
                    'status' => 'published',
                    'period_label' => $locked->period_label,
                    'closing_balance' => $locked->closing_balance,
                ],
            );

            return $locked->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function calculateAccountPeriod(
        string $mosqueId,
        FundAccount $account,
        CarbonImmutable $rangeStartUtc,
        CarbonImmutable $rangeEndUtc,
    ): array {
        $priorTotals = FinanceEntry::query()
            ->forMosque($mosqueId)
            ->where('fund_account_id', $account->id)
            ->where('status', FinanceEntryStatus::Posted->value)
            ->where('occurred_at', '<', $rangeStartUtc)
            ->whereIn('entry_type', [
                FinanceEntryType::OpeningBalance->value,
                FinanceEntryType::Income->value,
                FinanceEntryType::Expense->value,
            ])
            ->selectRaw('entry_type, COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('entry_type')
            ->pluck('total_amount', 'entry_type');

        $opening = bcadd(
            bcadd((string) ($priorTotals[FinanceEntryType::OpeningBalance->value] ?? '0.00'), (string) ($priorTotals[FinanceEntryType::Income->value] ?? '0.00'), 2),
            '0.00',
            2
        );
        $opening = bcsub($opening, (string) ($priorTotals[FinanceEntryType::Expense->value] ?? '0.00'), 2);

        $periodTotals = FinanceEntry::query()
            ->forMosque($mosqueId)
            ->where('fund_account_id', $account->id)
            ->where('status', FinanceEntryStatus::Posted->value)
            ->whereBetween('occurred_at', [$rangeStartUtc, $rangeEndUtc])
            ->whereIn('entry_type', [
                FinanceEntryType::OpeningBalance->value,
                FinanceEntryType::Income->value,
                FinanceEntryType::Expense->value,
            ])
            ->selectRaw('entry_type, COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('entry_type')
            ->pluck('total_amount', 'entry_type');

        $opening = bcadd($opening, (string) ($periodTotals[FinanceEntryType::OpeningBalance->value] ?? '0.00'), 2);
        $income = bcadd((string) ($periodTotals[FinanceEntryType::Income->value] ?? '0.00'), '0.00', 2);
        $expense = bcadd((string) ($periodTotals[FinanceEntryType::Expense->value] ?? '0.00'), '0.00', 2);
        $closing = bcsub(bcadd($opening, $income, 2), $expense, 2);

        $progressPercent = null;
        if ($account->target_amount !== null && bccomp((string) $account->target_amount, '0.00', 2) > 0) {
            $collected = bccomp($closing, '0.00', 2) > 0 ? $closing : '0.00';
            $ratio = bcmul(bcdiv($collected, (string) $account->target_amount, 6), '100', 2);
            $progressPercent = min(100.0, max(0.0, (float) $ratio));
        }

        return [
            'fund_account_id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'category' => $account->category,
            'show_on_tv' => $account->show_on_tv,
            'opening_balance' => $opening,
            'total_income' => $income,
            'total_expense' => $expense,
            'closing_balance' => $closing,
            'target_amount' => $account->target_amount !== null ? (string) $account->target_amount : null,
            'progress_percent' => $progressPercent,
            'formatted' => [
                'opening_balance' => IdrFormatter::format($opening),
                'total_income' => IdrFormatter::format($income),
                'total_expense' => IdrFormatter::format($expense),
                'closing_balance' => IdrFormatter::format($closing),
                'target_amount' => $account->target_amount !== null ? IdrFormatter::format((string) $account->target_amount) : null,
            ],
        ];
    }
}

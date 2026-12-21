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
        if ($periodEnd->lt($periodStart)) {
            throw new InvalidArgumentException(__('masjid.messages.end_after_start'));
        }

        if ($periodStart->diffInDays($periodEnd) > 366) {
            throw new InvalidArgumentException('Rentang laporan maksimal 366 hari.');
        }

        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $rangeStartUtc = $periodStart->setTimezone($tz)->startOfDay()->utc();
        $rangeEndUtc = $periodEnd->setTimezone($tz)->endOfDay()->utc();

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
            'period_start' => $periodStart->format('Y-m-d'),
            'period_end' => $periodEnd->format('Y-m-d'),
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

        return DB::transaction(function () use (
            $mosque,
            $account,
            $periodType,
            $periodLabel,
            $periodStart,
            $periodEnd,
            $openingTotal,
            $incomeTotal,
            $expenseTotal,
            $closingTotal,
            $snapshot,
            $actor
        ): FinanceReport {
            $maxVersion = (int) FinanceReport::query()
                ->forMosque($mosque->id)
                ->where('fund_account_id', $account?->id)
                ->whereDate('period_start', $periodStart->format('Y-m-d'))
                ->whereDate('period_end', $periodEnd->format('Y-m-d'))
                ->lockForUpdate()
                ->max('version');

            $report = FinanceReport::query()->create([
                'mosque_id' => $mosque->id,
                'fund_account_id' => $account?->id,
                'period_type' => $periodType,
                'period_label' => $periodLabel,
                'period_start' => $periodStart->format('Y-m-d'),
                'period_end' => $periodEnd->format('Y-m-d'),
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
        $priorEntries = FinanceEntry::query()
            ->forMosque($mosqueId)
            ->where('fund_account_id', $account->id)
            ->where('status', FinanceEntryStatus::Posted->value)
            ->where('occurred_at', '<', $rangeStartUtc)
            ->whereIn('entry_type', [
                FinanceEntryType::OpeningBalance->value,
                FinanceEntryType::Income->value,
                FinanceEntryType::Expense->value,
            ])
            ->get(['entry_type', 'amount']);

        $opening = '0.00';

        foreach ($priorEntries as $row) {
            if ($row->entry_type === FinanceEntryType::Expense) {
                $opening = bcsub($opening, (string) $row->amount, 2);
            } else {
                $opening = bcadd($opening, (string) $row->amount, 2);
            }
        }

        $periodEntries = FinanceEntry::query()
            ->forMosque($mosqueId)
            ->where('fund_account_id', $account->id)
            ->where('status', FinanceEntryStatus::Posted->value)
            ->whereBetween('occurred_at', [$rangeStartUtc, $rangeEndUtc])
            ->whereIn('entry_type', [
                FinanceEntryType::OpeningBalance->value,
                FinanceEntryType::Income->value,
                FinanceEntryType::Expense->value,
            ])
            ->get(['entry_type', 'amount']);

        $income = '0.00';
        $expense = '0.00';

        foreach ($periodEntries as $row) {
            if ($row->entry_type === FinanceEntryType::OpeningBalance) {
                $opening = bcadd($opening, (string) $row->amount, 2);
            } elseif ($row->entry_type === FinanceEntryType::Income) {
                $income = bcadd($income, (string) $row->amount, 2);
            } elseif ($row->entry_type === FinanceEntryType::Expense) {
                $expense = bcadd($expense, (string) $row->amount, 2);
            }
        }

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

    /**
     * @return list<array<string, mixed>>
     */
    public function ramadanFinanceSummary(Mosque $mosque): array
    {
        $ramadanCategories = [
            'ramadan_iftar',
            'ramadan_tarawih',
            'friday_infak',
            'zakat_fitrah',
        ];

        $accounts = FundAccount::query()
            ->forMosque($mosque->id)
            ->whereIn('category', $ramadanCategories)
            ->orderBy('name')
            ->get();

        $rows = [];

        foreach ($accounts as $account) {
            $entries = FinanceEntry::query()
                ->forMosque($mosque->id)
                ->where('fund_account_id', $account->id)
                ->where('status', FinanceEntryStatus::Posted->value)
                ->whereIn('entry_type', [
                    FinanceEntryType::OpeningBalance->value,
                    FinanceEntryType::Income->value,
                ])
                ->get(['amount']);

            $totalReceived = '0.00';
            foreach ($entries as $e) {
                $totalReceived = bcadd($totalReceived, (string) $e->amount, 2);
            }

            $latestApproved = FinanceReport::query()
                ->forMosque($mosque->id)
                ->where('status', 'published')
                ->where(function ($q) use ($account): void {
                    $q->where('fund_account_id', $account->id)->orWhereNull('fund_account_id');
                })
                ->orderByDesc('published_at')
                ->first();

            $rows[] = [
                'fund_account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'category' => $account->category,
                'total_received' => $totalReceived,
                'formatted_total' => IdrFormatter::format($totalReceived),
                'approved_report_id' => $latestApproved?->id,
                'approved_published_at' => $latestApproved?->published_at?->utc()->toIso8601String(),
            ];
        }

        return $rows;
    }
}

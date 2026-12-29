<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Http\Controllers\Controller;
use App\Models\FinanceEntry;
use App\Models\FinanceReport;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceLedgerService;
use App\Services\Finance\FinanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class FinanceEntryController extends Controller
{
    public function __construct(
        private readonly FinanceLedgerService $ledgerService,
        private readonly FinanceReportService $reportService,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $accountId = (string) $request->query('fund_account_id', '');
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('entry_type', '');
        $search = Str::limit(trim((string) $request->query('q', '')), 100, '');
        $escapedSearch = addcslashes($search, '%_\\');

        $entries = FinanceEntry::query()
            ->forMosque($mosque->id)
            ->with(['fundAccount', 'creator', 'poster', 'reversalEntry'])
            ->when($accountId !== '', fn ($q) => $q->where('fund_account_id', $accountId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($type !== '', fn ($q) => $q->where('entry_type', $type))
            ->when($search !== '', function ($q) use ($escapedSearch): void {
                $q->where(function ($sub) use ($escapedSearch): void {
                    $sub->where('description', 'like', "%{$escapedSearch}%")
                        ->orWhere('reference', 'like', "%{$escapedSearch}%");
                });
            })
            ->orderByDesc('occurred_at')
            ->paginate(25)
            ->withQueryString();

        $accounts = FundAccount::query()->forMosque($mosque->id)->orderBy('name')->get();

        return view('admin.finance.entries', [
            'entries' => $entries,
            'accounts' => $accounts,
            'activeAccounts' => $accounts->where('is_active', true),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'fund_account_id' => ['nullable', Rule::exists('fund_accounts', 'id')->where('mosque_id', $mosque->id)->where('is_active', true)],
            'entry_type' => ['required', Rule::in([FinanceEntryType::Income->value, FinanceEntryType::Expense->value, FinanceEntryType::OpeningBalance->value])],
            'amount' => ['required', 'string', 'max:32'],
            'occurred_at' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:240'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $fundAccountId = isset($validated['fund_account_id']) && $validated['fund_account_id'] !== ''
                ? (string) $validated['fund_account_id']
                : $this->resolveDefaultFundAccount($mosque, $user)->id;

            $payload = [
                ...$validated,
                'fund_account_id' => $fundAccountId,
                'counterparty_label' => null,
                'public_donor_consent' => false,
                'attachment_media_id' => null,
            ];

            if ($user->hasPermission('finance.post', $mosque->id)) {
                $entry = DB::transaction(function () use ($mosque, $payload, $user): FinanceEntry {
                    $draft = $this->ledgerService->createDraft($mosque, $payload, $user);

                    return $this->ledgerService->postDraft($draft, $user);
                });

                $this->ensurePublishedReportExists($mosque, $entry, $user);
                $this->snapshotService->publish($mosque, $user);

                $msg = match ($entry->entry_type) {
                    FinanceEntryType::Expense => __('masjid.messages.expense_posted'),
                    FinanceEntryType::Income => __('masjid.messages.income_posted'),
                    default => __('masjid.messages.published_live'),
                };

                return redirect()->route('admin.finance.entries.index')->with('status', $msg);
            }

            $this->ledgerService->createDraft($mosque, $payload, $user);

            return redirect()->route('admin.finance.entries.index')->with('status', __('masjid.messages.saved'));
        } catch (InvalidArgumentException|ConflictHttpException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['amount' => 'Gagal menyimpan transaksi keuangan. Periksa format nominal dan coba kembali.']);
        }
    }

    public function update(Request $request, FinanceEntry $entry): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($entry->mosque_id === $mosque->id, 404);

        if ($entry->status !== FinanceEntryStatus::Draft) {
            abort(409, __('masjid.messages.finance_locked'));
        }

        Gate::authorize('update', $entry);

        $validated = $request->validate([
            'fund_account_id' => ['nullable', Rule::exists('fund_accounts', 'id')->where('mosque_id', $mosque->id)->where('is_active', true)],
            'entry_type' => ['required', Rule::in([FinanceEntryType::Income->value, FinanceEntryType::Expense->value, FinanceEntryType::OpeningBalance->value])],
            'amount' => ['required', 'string', 'max:32'],
            'occurred_at' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:240'],
            'counterparty_label' => ['nullable', 'string', 'max:160'],
            'public_donor_consent' => ['nullable', 'boolean'],
        ]);

        if (! isset($validated['fund_account_id']) || $validated['fund_account_id'] === '') {
            unset($validated['fund_account_id']);
        }

        try {
            $this->ledgerService->updateDraft($entry, $validated, $user);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        } catch (ConflictHttpException $e) {
            abort(409, $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['amount' => 'Gagal memperbarui draf transaksi.']);
        }

        return redirect()->route('admin.finance.entries.index')->with('status', __('masjid.messages.saved'));
    }

    public function destroy(Request $request, FinanceEntry $entry): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($entry->mosque_id === $mosque->id, 404);

        if ($entry->status !== FinanceEntryStatus::Draft) {
            abort(409, __('masjid.messages.finance_locked'));
        }

        Gate::authorize('delete', $entry);

        try {
            $this->ledgerService->deleteDraft($entry, $user);
        } catch (ConflictHttpException $e) {
            abort(409, $e->getMessage());
        }

        return redirect()->route('admin.finance.entries.index')->with('status', __('masjid.messages.saved'));
    }

    public function post(Request $request, FinanceEntry $entry): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($entry->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('finance.post', $mosque->id), 403);

        if ($entry->status === FinanceEntryStatus::Draft) {
            Gate::authorize('post', $entry);
        }

        try {
            $posted = $this->ledgerService->postDraft($entry, $user);
            $this->ensurePublishedReportExists($mosque, $posted, $user);
            $this->snapshotService->publish($mosque, $user);
            $msg = $posted->entry_type === FinanceEntryType::Expense
                ? __('masjid.messages.expense_posted')
                : __('masjid.messages.income_posted');

            return back()->with('status', $msg);
        } catch (ConflictHttpException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reverse(Request $request, FinanceEntry $entry): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($entry->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('finance.post', $mosque->id), 403);

        if ($entry->status === FinanceEntryStatus::Posted && $entry->entry_type !== FinanceEntryType::Reversal) {
            Gate::authorize('reverse', $entry);
        }

        $validated = $request->validate([
            'reversal_reason' => ['required', 'string', 'min:10', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->ledgerService->reverseEntry($entry, $validated['reversal_reason'], $user, $validated['idempotency_key'] ?? null);
            $this->snapshotService->publish($mosque, $user);

            return back()->with('status', __('masjid.messages.entry_reversed'));
        } catch (ConflictHttpException $e) {
            abort(409, $e->getMessage());
        }
    }

    private function resolveDefaultFundAccount(Mosque $mosque, User $actor): FundAccount
    {
        return DB::transaction(function () use ($mosque, $actor): FundAccount {
            Mosque::query()->whereKey($mosque->id)->lockForUpdate()->first();

            $account = FundAccount::query()
                ->forMosque($mosque->id)
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN code = 'KAS-OPS' THEN 0 WHEN category = 'operational' THEN 1 ELSE 2 END")
                ->orderBy('name')
                ->first();

            if ($account !== null) {
                return $account;
            }

            $hasAnyAccount = FundAccount::query()->forMosque($mosque->id)->exists();

            if (! $hasAnyAccount) {
                return FundAccount::query()->create([
                    'mosque_id' => $mosque->id,
                    'code' => 'KAS-OPS',
                    'name' => 'Kas Operasional / Takmir',
                    'category' => 'operational',
                    'is_active' => true,
                    'show_on_tv' => true,
                    'created_by' => $actor->id,
                ]);
            }

            throw new ConflictHttpException('Tidak ada rekening dana aktif. Aktifkan minimal satu rekening dana terlebih dahulu.');
        });
    }

    private function ensurePublishedReportExists(Mosque $mosque, FinanceEntry $entry, User $actor): void
    {
        if (! $actor->hasPermission('finance.report', $mosque->id)) {
            return;
        }

        $hasPublishedReport = FinanceReport::query()
            ->forMosque($mosque->id)
            ->where('status', 'published')
            ->whereNotNull('approved_at')
            ->exists();

        if ($hasPublishedReport) {
            return;
        }

        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $occurredLocal = CarbonImmutable::instance($entry->occurred_at)->setTimezone($tz);
        $periodStart = $occurredLocal->startOfMonth();
        $periodEnd = $occurredLocal->endOfMonth();
        $periodLabel = 'Laporan Kas '.$periodStart->locale('id')->translatedFormat('F Y');

        $report = $this->reportService->generateReport(
            mosque: $mosque,
            account: null,
            periodType: 'monthly',
            periodLabel: $periodLabel,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            actor: $actor,
        );

        $this->reportService->approveAndPublish($report, $actor);
    }
}

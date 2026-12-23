<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Http\Controllers\Controller;
use App\Models\FinanceEntry;
use App\Models\FundAccount;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class FinanceEntryController extends Controller
{
    public function __construct(
        private readonly FinanceLedgerService $ledgerService,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $accountId = (string) $request->query('fund_account_id', '');
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('entry_type', '');
        $search = trim((string) $request->query('q', ''));

        $entries = FinanceEntry::query()
            ->forMosque($mosque->id)
            ->with(['fundAccount', 'creator', 'poster', 'reversalEntry'])
            ->when($accountId !== '', fn ($q) => $q->where('fund_account_id', $accountId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($type !== '', fn ($q) => $q->where('entry_type', $type))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('description', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('occurred_at')
            ->paginate(25)
            ->withQueryString();

        $accounts = FundAccount::query()->forMosque($mosque->id)->orderBy('name')->get();
        $receiptMedia = MediaAsset::query()->forMosque($mosque->id)->where('kind', 'receipt')->orderByDesc('created_at')->limit(30)->get();

        return view('admin.finance.entries', [
            'entries' => $entries,
            'accounts' => $accounts,
            'activeAccounts' => $accounts->where('is_active', true),
            'receiptMedia' => $receiptMedia,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'fund_account_id' => ['required', Rule::exists('fund_accounts', 'id')->where('mosque_id', $mosque->id)],
            'entry_type' => ['required', Rule::in([FinanceEntryType::Income->value, FinanceEntryType::Expense->value, FinanceEntryType::OpeningBalance->value])],
            'amount' => ['required', 'string', 'max:32'],
            'occurred_at' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:240'],
            'counterparty_label' => ['nullable', 'string', 'max:160'],
            'public_donor_consent' => ['nullable', 'boolean'],
            'attachment_media_id' => ['nullable', Rule::exists('media_assets', 'id')->where('mosque_id', $mosque->id)],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'post_immediately' => ['nullable', 'boolean'],
        ]);

        try {
            $entry = $this->ledgerService->createDraft($mosque, $validated, $user);

            if ($request->boolean('post_immediately') && $user->hasPermission('finance.post', $mosque->id)) {
                $entry = $this->ledgerService->postDraft($entry, $user);
                $this->snapshotService->publish($mosque, $user);
                $msg = $entry->entry_type === FinanceEntryType::Expense
                    ? __('masjid.messages.expense_posted')
                    : __('masjid.messages.income_posted');

                return redirect()->route('admin.finance.entries.index')->with('status', $msg);
            }

            return redirect()->route('admin.finance.entries.index')->with('status', __('masjid.messages.saved'));
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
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

        $validated = $request->validate([
            'fund_account_id' => ['required', Rule::exists('fund_accounts', 'id')->where('mosque_id', $mosque->id)],
            'entry_type' => ['required', Rule::in([FinanceEntryType::Income->value, FinanceEntryType::Expense->value, FinanceEntryType::OpeningBalance->value])],
            'amount' => ['required', 'string', 'max:32'],
            'occurred_at' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:240'],
            'counterparty_label' => ['nullable', 'string', 'max:160'],
            'public_donor_consent' => ['nullable', 'boolean'],
        ]);

        $this->ledgerService->updateDraft($entry, $validated, $user);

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

        $this->ledgerService->deleteDraft($entry, $user);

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

        try {
            $posted = $this->ledgerService->postDraft($entry, $user);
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
}

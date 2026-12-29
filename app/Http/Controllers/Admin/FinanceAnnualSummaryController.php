<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FinanceAnnualSummary;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Support\IdrFormatter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class FinanceAnnualSummaryController extends Controller
{
    private const MAX_DECIMAL_AMOUNT = '9999999999999.99';

    private const MIN_DECIMAL_AMOUNT = '-9999999999999.99';

    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $nowLocal = now($tz);
        $currentYear = (int) $nowLocal->format('Y');
        $currentMonth = (int) $nowLocal->format('n');

        $summaries = FinanceAnnualSummary::query()
            ->forMosque($mosque->id)
            ->with(['creator', 'updater'])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        $latestClosingBalance = $summaries->first()?->closing_balance;

        return view('admin.finance.annual-summaries', [
            'summaries' => $summaries,
            'currentYear' => $currentYear,
            'currentMonth' => $currentMonth,
            'monthOptions' => FinanceAnnualSummary::MONTH_NAMES,
            'latestClosingBalance' => $latestClosingBalance !== null ? (string) $latestClosingBalance : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => [
                'required',
                'integer',
                'between:1,12',
                Rule::unique('finance_annual_summaries', 'month')
                    ->where('mosque_id', $mosque->id)
                    ->where('year', (int) $request->input('year')),
            ],
            'title' => ['nullable', 'string', 'max:120'],
            'total_income' => ['required', 'string', 'max:32'],
            'total_expense' => ['required', 'string', 'max:32'],
            'closing_balance' => ['required', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:300'],
            'show_on_tv' => ['nullable', 'boolean'],
        ], [
            'month.unique' => 'Rekap saldo untuk bulan dan tahun tersebut sudah ada. Silakan ubah data yang sudah tersedia.',
        ]);

        $parsed = $this->parseSummaryAmounts($validated);
        if (is_array($parsed['errors'])) {
            return back()->withInput()->withErrors($parsed['errors']);
        }

        $title = trim((string) ($validated['title'] ?? ''));
        $notes = trim((string) ($validated['notes'] ?? ''));

        try {
            $summary = FinanceAnnualSummary::query()->create([
                'mosque_id' => $mosque->id,
                'year' => (int) $validated['year'],
                'month' => (int) $validated['month'],
                'title' => $title !== '' ? $title : null,
                'total_income' => $parsed['total_income'],
                'total_expense' => $parsed['total_expense'],
                'closing_balance' => $parsed['closing_balance'],
                'notes' => $notes !== '' ? $notes : null,
                'show_on_tv' => $request->boolean('show_on_tv'),
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['month' => 'Rekap saldo untuk bulan dan tahun tersebut sudah ada. Silakan ubah data yang sudah tersedia.']);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['closing_balance' => 'Gagal menyimpan rekap saldo. Periksa kembali nominal yang dimasukkan.']);
        }

        $this->audit->record(
            action: 'finance.annual_summary_created',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $summary,
            after: $summary->only(['year', 'month', 'title', 'total_income', 'total_expense', 'closing_balance', 'show_on_tv']),
        );

        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.finance.annual-summaries.index')
            ->with('status', __('masjid.messages.published_live'));
    }

    public function update(Request $request, FinanceAnnualSummary $annualSummary): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($annualSummary->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => [
                'required',
                'integer',
                'between:1,12',
                Rule::unique('finance_annual_summaries', 'month')
                    ->where('mosque_id', $mosque->id)
                    ->where('year', (int) $request->input('year'))
                    ->ignore($annualSummary->id),
            ],
            'title' => ['nullable', 'string', 'max:120'],
            'total_income' => ['required', 'string', 'max:32'],
            'total_expense' => ['required', 'string', 'max:32'],
            'closing_balance' => ['required', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:300'],
            'show_on_tv' => ['nullable', 'boolean'],
        ], [
            'month.unique' => 'Rekap saldo untuk bulan dan tahun tersebut sudah ada.',
        ]);

        $parsed = $this->parseSummaryAmounts($validated);
        if (is_array($parsed['errors'])) {
            return back()->withInput()->withErrors($parsed['errors']);
        }

        $before = $annualSummary->only(['year', 'month', 'title', 'total_income', 'total_expense', 'closing_balance', 'notes', 'show_on_tv']);
        $title = trim((string) ($validated['title'] ?? ''));
        $notes = trim((string) ($validated['notes'] ?? ''));

        try {
            $annualSummary->update([
                'year' => (int) $validated['year'],
                'month' => (int) $validated['month'],
                'title' => $title !== '' ? $title : null,
                'total_income' => $parsed['total_income'],
                'total_expense' => $parsed['total_expense'],
                'closing_balance' => $parsed['closing_balance'],
                'notes' => $notes !== '' ? $notes : null,
                'show_on_tv' => $request->boolean('show_on_tv'),
                'updated_by' => $user->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['month' => 'Rekap saldo untuk bulan dan tahun tersebut sudah ada.']);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['closing_balance' => 'Gagal memperbarui rekap saldo.']);
        }

        $this->audit->record(
            action: 'finance.annual_summary_updated',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $annualSummary,
            before: $before,
            after: $annualSummary->only(['year', 'month', 'title', 'total_income', 'total_expense', 'closing_balance', 'notes', 'show_on_tv']),
        );

        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.finance.annual-summaries.index')
            ->with('status', __('masjid.messages.published_live'));
    }

    public function toggle(Request $request, FinanceAnnualSummary $annualSummary): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($annualSummary->mosque_id === $mosque->id, 404);

        $annualSummary->update([
            'show_on_tv' => ! $annualSummary->show_on_tv,
            'updated_by' => $user->id,
        ]);

        $this->audit->record(
            action: 'finance.annual_summary_toggled',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: $annualSummary,
            after: ['year' => $annualSummary->year, 'month' => $annualSummary->month, 'show_on_tv' => $annualSummary->show_on_tv],
        );

        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.published_live'));
    }

    public function destroy(Request $request, FinanceAnnualSummary $annualSummary): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($annualSummary->mosque_id === $mosque->id, 404);

        $snapshot = $annualSummary->only(['id', 'year', 'month', 'title', 'total_income', 'total_expense', 'closing_balance']);
        $summaryId = $annualSummary->id;

        $annualSummary->delete();

        $this->audit->record(
            action: 'finance.annual_summary_deleted',
            mosqueId: $mosque->id,
            actorUser: $user,
            target: FinanceAnnualSummary::class,
            targetId: $summaryId,
            before: $snapshot,
        );

        $this->snapshotService->publish($mosque, $user);

        return redirect()->route('admin.finance.annual-summaries.index')
            ->with('status', __('masjid.messages.published_live'));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{total_income: ?string, total_expense: ?string, closing_balance: ?string, errors: array<string, string>|null}
     */
    private function parseSummaryAmounts(array $validated): array
    {
        $errors = [];
        $parsed = [
            'total_income' => null,
            'total_expense' => null,
            'closing_balance' => null,
        ];

        foreach (['total_income', 'total_expense', 'closing_balance'] as $field) {
            try {
                $val = IdrFormatter::normalizeDecimal((string) $validated[$field]);
                if ($field !== 'closing_balance' && bccomp($val, '0.00', 2) < 0) {
                    $errors[$field] = $field === 'total_income'
                        ? 'Total pemasukan tidak boleh negatif.'
                        : 'Total pengeluaran tidak boleh negatif.';

                    continue;
                }
                if (bccomp($val, self::MAX_DECIMAL_AMOUNT, 2) > 0 || bccomp($val, self::MIN_DECIMAL_AMOUNT, 2) < 0) {
                    $errors[$field] = 'Nominal melebihi batas maksimum yang didukung sistem.';

                    continue;
                }
                $parsed[$field] = $val;
            } catch (InvalidArgumentException $e) {
                $errors[$field] = $e->getMessage();
            }
        }

        return [
            'total_income' => $parsed['total_income'],
            'total_expense' => $parsed['total_expense'],
            'closing_balance' => $parsed['closing_balance'],
            'errors' => $errors !== [] ? $errors : null,
        ];
    }
}

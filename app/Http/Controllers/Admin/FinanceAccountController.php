<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Support\IdrFormatter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class FinanceAccountController extends Controller
{
    private const MAX_DECIMAL_AMOUNT = '9999999999999.99';

    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $accounts = FundAccount::query()
            ->forMosque($mosque->id)
            ->withCount('entries')
            ->orderBy('name')
            ->get();

        return view('admin.finance.accounts', ['accounts' => $accounts]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();

        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code', ''))),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('fund_accounts', 'code')->where('mosque_id', $mosque->id)],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:operational,development,social,ziswaf,ramadan_iftar,ramadan_tarawih,friday_infak,zakat_fitrah,other'],
            'target_amount' => ['nullable', 'string', 'max:32'],
            'show_on_tv' => ['nullable', 'boolean'],
        ]);

        try {
            $target = $this->parseTargetAmount($validated['target_amount'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['target_amount' => $e->getMessage()]);
        }

        $account = FundAccount::query()->create([
            'mosque_id' => $mosque->id,
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'target_amount' => $target,
            'is_active' => true,
            'show_on_tv' => $request->boolean('show_on_tv'),
            'created_by' => $user->id,
        ]);

        $this->audit->record('finance.account_created', $mosque->id, $user, target: $account, after: $account->only(['code', 'name', 'category', 'show_on_tv']));

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function update(Request $request, FundAccount $account): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($account->mosque_id === $mosque->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'target_amount' => ['nullable', 'string', 'max:32'],
            'is_active' => ['nullable', 'boolean'],
            'show_on_tv' => ['nullable', 'boolean'],
        ]);

        try {
            $target = $this->parseTargetAmount($validated['target_amount'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['target_amount' => $e->getMessage()]);
        }

        $before = $account->only(['name', 'target_amount', 'is_active', 'show_on_tv']);

        $account->update([
            'name' => trim($validated['name']),
            'target_amount' => $target,
            'is_active' => $request->boolean('is_active'),
            'show_on_tv' => $request->boolean('show_on_tv'),
        ]);

        $this->audit->record('finance.account_updated', $mosque->id, $user, target: $account, before: $before, after: $account->only(['name', 'target_amount', 'is_active', 'show_on_tv']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.saved'));
    }

    private function parseTargetAmount(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $normalized = IdrFormatter::normalizeDecimal($raw);
        if (bccomp($normalized, '0.00', 2) < 0) {
            throw new InvalidArgumentException('Target nominal tidak boleh bernilai negatif.');
        }
        if (bccomp($normalized, self::MAX_DECIMAL_AMOUNT, 2) > 0) {
            throw new InvalidArgumentException('Target nominal melebihi batas maksimum sistem.');
        }

        return $normalized;
    }
}

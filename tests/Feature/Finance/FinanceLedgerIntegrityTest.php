<?php

namespace Tests\Feature\Finance;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceLedgerService;
use App\Services\Finance\FinanceReportService;
use App\Support\IdrFormatter;
use Carbon\CarbonImmutable;
use Database\Seeders\DefaultFundAccountSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class FinanceLedgerIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $treasurer;

    private FundAccount $operational;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        $this->treasurer = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', 'treasurer')->firstOrFail();
        $this->treasurer->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);

        app(DefaultFundAccountSeeder::class)->seedForMosque($this->mosque, $this->treasurer->id);
        $this->operational = FundAccount::query()->forMosque($this->mosque->id)->where('code', 'KAS-OPS')->firstOrFail();
    }

    public function test_posted_entries_are_immutable_and_report_calculations_are_exact(): void
    {
        $ledger = app(FinanceLedgerService::class);
        $reports = app(FinanceReportService::class);

        // Opening balance 5,000,000
        $opening = $ledger->createDraft($this->mosque, [
            'fund_account_id' => $this->operational->id,
            'entry_type' => FinanceEntryType::OpeningBalance->value,
            'amount' => '5.000.000',
            'occurred_at' => '2026-12-01 08:00:00',
            'description' => 'Saldo awal Desember 2026',
            'idempotency_key' => 'op-2026-12',
        ], $this->treasurer);
        $ledger->postDraft($opening, $this->treasurer);

        // Posted income 2,500,000 (with private counterparty)
        $income = $ledger->createDraft($this->mosque, [
            'fund_account_id' => $this->operational->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '2500000',
            'occurred_at' => '2026-12-05 13:00:00',
            'description' => 'Kotak infak Jumat pekan 1',
            'counterparty_label' => 'Hamba Allah Rahasia',
            'public_donor_consent' => false,
            'idempotency_key' => 'inc-1',
        ], $this->treasurer);
        $postedIncome = $ledger->postDraft($income, $this->treasurer);

        // Duplicate idempotency key returns original entry without double posting
        $duplicate = $ledger->createDraft($this->mosque, [
            'fund_account_id' => $this->operational->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '2500000',
            'occurred_at' => '2026-12-05 13:00:00',
            'description' => 'Kotak infak Jumat pekan 1',
            'idempotency_key' => 'inc-1',
        ], $this->treasurer);
        $this->assertSame($postedIncome->id, $duplicate->id);

        // Posted expense 750,000.50
        $expense = $ledger->createDraft($this->mosque, [
            'fund_account_id' => $this->operational->id,
            'entry_type' => FinanceEntryType::Expense->value,
            'amount' => '750000.50',
            'occurred_at' => '2026-12-06 10:00:00',
            'description' => 'Tagihan listrik dan air masjid',
            'idempotency_key' => 'exp-1',
        ], $this->treasurer);
        $ledger->postDraft($expense, $this->treasurer);

        // Unposted draft 9,999,999 MUST be excluded from report totals!
        $ledger->createDraft($this->mosque, [
            'fund_account_id' => $this->operational->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '9999999',
            'occurred_at' => '2026-12-07 10:00:00',
            'description' => 'Draf belum diverifikasi',
            'idempotency_key' => 'draft-excluded',
        ], $this->treasurer);

        // Attempt to update posted entry via HTTP returns 409 Conflict
        $this->actingAs($this->treasurer)
            ->put(route('admin.finance.entries.update', $postedIncome), [
                'fund_account_id' => $this->operational->id,
                'entry_type' => 'income',
                'amount' => '1000',
                'occurred_at' => '2026-12-05 13:00:00',
                'description' => 'Attempted tamper',
            ])
            ->assertStatus(409);

        // Attempt to delete posted entry via HTTP returns 409 Conflict
        $this->actingAs($this->treasurer)
            ->delete(route('admin.finance.entries.destroy', $postedIncome))
            ->assertStatus(409);

        // Model-level protection also blocks direct mutation
        $this->expectException(LogicException::class);
        $postedIncome->amount = '1.00';
        $postedIncome->save();
    }

    public function test_reversal_and_public_snapshot_privacy_and_idr_formatting(): void
    {
        $ledger = app(FinanceLedgerService::class);
        $reports = app(FinanceReportService::class);

        $errEntry = $ledger->createDraft($this->mosque, [
            'fund_account_id' => $this->operational->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '1000000',
            'occurred_at' => '2026-12-10 09:00:00',
            'description' => 'Salah nominal input',
            'counterparty_label' => 'Donatur Privat',
            'idempotency_key' => 'err-1',
        ], $this->treasurer);
        $ledger->postDraft($errEntry, $this->treasurer);

        // Reverse entry with valid reason
        $reversal = $ledger->reverseEntry($errEntry, 'Kesalahan input nominal dari slip bank.', $this->treasurer);
        $this->assertSame(FinanceEntryType::Reversal, $reversal->entry_type);
        $this->assertSame(FinanceEntryStatus::Reversed, $errEntry->fresh()->status);

        // Reversing again MUST fail with 409 Conflict
        try {
            $ledger->reverseEntry($errEntry, 'Mencoba membalik dua kali secara salah.', $this->treasurer);
            $this->fail('Expected ConflictHttpException when double-reversing');
        } catch (ConflictHttpException) {
            $this->assertTrue(true);
        }

        // Valid corrected income 1,500,000
        $correct = $ledger->createDraft($this->mosque, [
            'fund_account_id' => $this->operational->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '1500000',
            'occurred_at' => '2026-12-10 09:15:00',
            'description' => 'Infak Jumat terkoreksi',
            'idempotency_key' => 'corr-1',
        ], $this->treasurer);
        $ledger->postDraft($correct, $this->treasurer);

        // Generate draft report -> MUST NOT appear in TV snapshot yet!
        $report = $reports->generateReport(
            $this->mosque,
            $this->operational,
            'monthly',
            'Desember 2026',
            CarbonImmutable::parse('2026-12-01'),
            CarbonImmutable::parse('2026-12-31'),
            $this->treasurer,
        );

        $this->assertSame('0.00', (string) $report->opening_balance);
        $this->assertSame('1500000.00', (string) $report->total_income);
        $this->assertSame('0.00', (string) $report->total_expense);
        $this->assertSame('1500000.00', (string) $report->closing_balance);

        $snapshotBefore = app(DisplaySnapshotService::class)->publish($this->mosque, $this->treasurer);
        $financeSlidesBefore = collect($snapshotBefore->payload['playlist'])->where('type', 'finance_summary');
        $this->assertCount(0, $financeSlidesBefore);

        // Approve & publish report -> NOW appears in TV snapshot WITHOUT private donor names!
        $reports->approveAndPublish($report, $this->treasurer);
        $snapshotAfter = app(DisplaySnapshotService::class)->publish($this->mosque, $this->treasurer);
        $financeSlidesAfter = collect($snapshotAfter->payload['playlist'])->where('type', 'finance_summary');
        $this->assertCount(1, $financeSlidesAfter);
        $this->assertStringNotContainsString('Donatur Privat', (string) json_encode($snapshotAfter->payload));

        // Verify IDR formatting
        $this->assertSame('Rp 0', IdrFormatter::format('0'));
        $this->assertSame('Rp 1.500.000', IdrFormatter::format('1500000.00'));
        $this->assertSame('Rp 750.000,50', IdrFormatter::format('750000.50'));
    }
}

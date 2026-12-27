<?php

namespace Tests\Feature\Finance;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Models\FinanceEntry;
use App\Models\FinanceReport;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Support\IdrFormatter;
use Carbon\CarbonImmutable;
use Database\Seeders\DefaultFundAccountSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceEntryWorkflowTest extends TestCase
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
        $this->treasurer = User::factory()->create(['is_active' => true, 'locale' => 'id']);
        $role = Role::query()->where('slug', 'treasurer')->firstOrFail();
        $this->treasurer->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);

        app(DefaultFundAccountSeeder::class)->seedForMosque($this->mosque, $this->treasurer->id);
        $this->operational = FundAccount::query()
            ->forMosque($this->mosque->id)
            ->where('code', 'KAS-OPS')
            ->firstOrFail();
    }

    public function test_finance_entries_create_form_hides_removed_fields_and_uses_updated_labels_and_placeholders(): void
    {
        $response = $this->actingAs($this->treasurer)
            ->get(route('admin.finance.entries.index'))
            ->assertOk();

        $html = $response->getContent();
        $this->assertIsString($html);

        $storeAction = route('admin.finance.entries.store');
        $matched = preg_match('/<form[^>]*action="'.preg_quote($storeAction, '/').'"[^>]*>(.*?)<\/form>/s', $html, $matches);
        $this->assertSame(1, $matched, 'Create finance entry form should be present.');

        $createFormHtml = $matches[1];

        $this->assertStringNotContainsString('name="fund_account_id"', $createFormHtml);
        $this->assertStringNotContainsString('Rekening Dana', $createFormHtml);
        $this->assertStringNotContainsString('name="reference"', $createFormHtml);
        $this->assertStringNotContainsString('Nomor Referensi / Kwitansi', $createFormHtml);
        $this->assertStringNotContainsString('name="counterparty_label"', $createFormHtml);
        $this->assertStringNotContainsString('Nama Donatur / Pihak', $createFormHtml);
        $this->assertStringNotContainsString('name="attachment_media_id"', $createFormHtml);
        $this->assertStringNotContainsString('Lampiran Kwitansi Privat', $createFormHtml);
        $this->assertStringNotContainsString('name="public_donor_consent"', $createFormHtml);
        $this->assertStringNotContainsString('Persetujuan tampilkan nama donatur', $createFormHtml);
        $this->assertStringNotContainsString('name="post_immediately"', $createFormHtml);
        $this->assertStringNotContainsString('Langsung Posting &amp; Perbarui Layar TV', $createFormHtml);

        $this->assertStringContainsString('Nama Pemasukan', $createFormHtml);
        $this->assertStringContainsString('<textarea', $createFormHtml);
        $this->assertStringContainsString('name="description"', $createFormHtml);
        $this->assertStringContainsString('placeholder="Misal: Infaq Jumat"', $createFormHtml);
        $this->assertStringContainsString('placeholder="Rp. 10.000"', $createFormHtml);
        $this->assertStringContainsString('x-data="idrCurrencyInput()"', $createFormHtml);
    }

    public function test_saving_entry_without_fund_account_or_checkboxes_auto_posts_and_publishes_to_tv_display(): void
    {
        $occurredAt = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d\TH:i');

        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.entries.store'), [
                'entry_type' => FinanceEntryType::Income->value,
                'amount' => 'Rp. 10.000',
                'occurred_at' => $occurredAt,
                'description' => 'Infaq Jumat',
                'reference' => '',
            ])
            ->assertRedirect(route('admin.finance.entries.index'))
            ->assertSessionHas('status');

        $entry = FinanceEntry::query()->forMosque($this->mosque->id)->firstOrFail();

        $this->assertSame($this->operational->id, $entry->fund_account_id);
        $this->assertSame(FinanceEntryType::Income, $entry->entry_type);
        $this->assertSame('10000.00', (string) $entry->amount);
        $this->assertSame('Infaq Jumat', $entry->description);
        $this->assertSame(FinanceEntryStatus::Posted, $entry->status);
        $this->assertSame($this->treasurer->id, $entry->posted_by);
        $this->assertNotNull($entry->posted_at);
        $this->assertNull($entry->counterparty_label);
        $this->assertFalse($entry->public_donor_consent);
        $this->assertNull($entry->attachment_media_id);

        $this->assertSame(
            1,
            FinanceReport::query()->forMosque($this->mosque->id)->where('status', 'published')->count()
        );

        $payload = app(DisplaySnapshotService::class)->currentLivePayload($this->mosque);
        $financeSlide = collect($payload['playlist'])->firstWhere('type', 'finance_summary');

        $this->assertNotNull($financeSlide);
        $this->assertSame('Infaq Jumat', $financeSlide['data']['income_entries'][0]['description']);
        $this->assertSame('Rp 10.000', $financeSlide['data']['income_entries'][0]['formatted_amount']);
        $this->assertSame('Rp 10.000', $financeSlide['data']['total_income']);
        $this->assertSame('Rp 10.000', $financeSlide['data']['closing_balance']);
    }

    public function test_subsequent_entries_update_tv_snapshot_totals_without_duplicating_published_report(): void
    {
        $nowLocal = CarbonImmutable::now('Asia/Jakarta');

        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.entries.store'), [
                'entry_type' => FinanceEntryType::Income->value,
                'amount' => 'Rp. 1.000.000',
                'occurred_at' => $nowLocal->subMinutes(10)->format('Y-m-d\TH:i'),
                'description' => 'Infaq Jumat Pekan 1',
            ])
            ->assertRedirect(route('admin.finance.entries.index'));

        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.entries.store'), [
                'entry_type' => FinanceEntryType::Expense->value,
                'amount' => 'Rp. 250.000',
                'occurred_at' => $nowLocal->format('Y-m-d\TH:i'),
                'description' => 'Bayar listrik & air',
            ])
            ->assertRedirect(route('admin.finance.entries.index'));

        $this->assertSame(
            1,
            FinanceReport::query()->forMosque($this->mosque->id)->where('status', 'published')->count()
        );

        $payload = app(DisplaySnapshotService::class)->currentLivePayload($this->mosque);
        $financeSlide = collect($payload['playlist'])->firstWhere('type', 'finance_summary');

        $this->assertNotNull($financeSlide);
        $this->assertSame('Rp 1.000.000', $financeSlide['data']['total_income']);
        $this->assertSame('Rp 250.000', $financeSlide['data']['total_expense']);
        $this->assertSame('Rp 750.000', $financeSlide['data']['closing_balance']);
        $this->assertSame('Bayar listrik & air', $financeSlide['data']['expense_entries'][0]['description']);
        $this->assertSame('Rp 250.000', $financeSlide['data']['expense_entries'][0]['formatted_amount']);
    }

    public function test_saving_entry_auto_creates_default_fund_account_when_mosque_has_none(): void
    {
        FundAccount::query()->forMosque($this->mosque->id)->delete();

        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.entries.store'), [
                'entry_type' => FinanceEntryType::Income->value,
                'amount' => 'Rp. 50.000',
                'occurred_at' => CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'description' => 'Infaq Kotak Amal',
            ])
            ->assertRedirect(route('admin.finance.entries.index'))
            ->assertSessionHas('status');

        $account = FundAccount::query()->forMosque($this->mosque->id)->where('code', 'KAS-OPS')->first();
        $this->assertNotNull($account);

        $entry = FinanceEntry::query()->forMosque($this->mosque->id)->firstOrFail();
        $this->assertSame($account->id, $entry->fund_account_id);
        $this->assertSame(FinanceEntryStatus::Posted, $entry->status);
    }

    public function test_idr_formatter_normalizes_dot_prefixed_rp_and_standard_formats(): void
    {
        $this->assertSame('10000.00', IdrFormatter::normalizeDecimal('Rp. 10.000'));
        $this->assertSame('1500000.00', IdrFormatter::normalizeDecimal('Rp. 1.500.000'));
        $this->assertSame('25000.00', IdrFormatter::normalizeDecimal('rp.25.000'));
        $this->assertSame('500.00', IdrFormatter::normalizeDecimal('RP. 500'));
        $this->assertSame('10000.00', IdrFormatter::normalizeDecimal('Rp 10.000'));
        $this->assertSame('250000.00', IdrFormatter::normalizeDecimal('IDR 250.000'));
        $this->assertSame('10000.00', IdrFormatter::normalizeDecimal('10.000'));
        $this->assertSame('750000.50', IdrFormatter::normalizeDecimal('750.000,50'));
        $this->assertSame('750000.50', IdrFormatter::normalizeDecimal('750000.50'));
        $this->assertSame('-10000.00', IdrFormatter::normalizeDecimal('-Rp. 10.000'));
    }
}

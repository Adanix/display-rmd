<?php

namespace Tests\Feature\Finance;

use App\Enums\FinanceEntryType;
use App\Models\FinanceAnnualSummary;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use Carbon\CarbonImmutable;
use Database\Seeders\DefaultFundAccountSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceAnnualSummaryTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $superAdmin;

    private User $treasurer;

    private User $takmir;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        app(DefaultFundAccountSeeder::class)->seedForMosque($this->mosque);

        $this->superAdmin = $this->createUserWithRole('super_admin');
        $this->treasurer = $this->createUserWithRole('treasurer');
        $this->takmir = $this->createUserWithRole('admin_takmir');
        $this->editor = $this->createUserWithRole('content_editor');
    }

    public function test_rbac_restricts_annual_summaries_to_treasurer_and_super_admin(): void
    {
        $this->actingAs($this->treasurer)->get(route('admin.finance.annual-summaries.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.finance.annual-summaries.index'))->assertOk();
        $this->actingAs($this->takmir)->get(route('admin.finance.annual-summaries.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.finance.annual-summaries.index'))->assertForbidden();
    }

    public function test_full_manual_monthly_crud_preserves_treasurer_values_and_perpetual_balance(): void
    {
        $nowLocal = now('Asia/Jakarta');
        $currentYear = (int) $nowLocal->format('Y');
        $currentMonth = (int) $nowLocal->format('n');

        // Create monthly summary with manual closing_balance NOT equal to (total_income - total_expense)
        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.annual-summaries.store'), [
                'year' => $currentYear,
                'month' => $currentMonth,
                'title' => "Rekap Kas {$currentMonth}/{$currentYear}",
                'total_income' => 'Rp. 50.000.000',
                'total_expense' => 'Rp. 20.000.000',
                'closing_balance' => 'Rp. 42.500.000',
                'notes' => 'Saldo akhir perpetual.',
                'show_on_tv' => '1',
            ])
            ->assertRedirect(route('admin.finance.annual-summaries.index'))
            ->assertSessionHas('status');

        $summary = FinanceAnnualSummary::query()
            ->forMosque($this->mosque->id)
            ->where('year', $currentYear)
            ->where('month', $currentMonth)
            ->firstOrFail();

        $this->assertSame('50000000.00', (string) $summary->total_income);
        $this->assertSame('20000000.00', (string) $summary->total_expense);
        $this->assertSame('42500000.00', (string) $summary->closing_balance);
        $this->assertTrue($summary->show_on_tv);

        // Index page prefills latest perpetual closing balance for the next month entry
        $this->actingAs($this->treasurer)
            ->get(route('admin.finance.annual-summaries.index'))
            ->assertOk()
            ->assertSee('value="42500000.00"', false);

        // Duplicate (year, month) within same mosque fails validation
        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.annual-summaries.store'), [
                'year' => $currentYear,
                'month' => $currentMonth,
                'total_income' => 'Rp. 1.000.000',
                'total_expense' => 'Rp. 500.000',
                'closing_balance' => 'Rp. 500.000',
                'show_on_tv' => '1',
            ])
            ->assertSessionHasErrors('month');

        // Update with negative manual closing balance
        $this->actingAs($this->treasurer)
            ->put(route('admin.finance.annual-summaries.update', $summary), [
                'year' => $currentYear,
                'month' => $currentMonth,
                'title' => "Rekap Revisi {$currentMonth}/{$currentYear}",
                'total_income' => 'Rp. 52.000.000',
                'total_expense' => 'Rp. 55.000.000',
                'closing_balance' => '-Rp. 500.000',
                'notes' => 'Defisit sementara sesuai perhitungan bendahara.',
                'show_on_tv' => '1',
            ])
            ->assertRedirect(route('admin.finance.annual-summaries.index'));

        $summary->refresh();
        $this->assertSame("Rekap Revisi {$currentMonth}/{$currentYear}", $summary->title);
        $this->assertSame('52000000.00', (string) $summary->total_income);
        $this->assertSame('55000000.00', (string) $summary->total_expense);
        $this->assertSame('-500000.00', (string) $summary->closing_balance);

        // Toggle off hides finance_balance slide from TV
        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.annual-summaries.toggle', $summary))
            ->assertRedirect();
        $this->assertFalse($summary->fresh()->show_on_tv);

        $payloadHidden = app(DisplaySnapshotService::class)->currentLivePayload($this->mosque);
        $this->assertNull(collect($payloadHidden['playlist'])->firstWhere('type', 'finance_balance'));

        // Toggle back on shows finance_balance slide again
        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.annual-summaries.toggle', $summary))
            ->assertRedirect();
        $payloadShown = app(DisplaySnapshotService::class)->currentLivePayload($this->mosque);
        $balanceSlide = collect($payloadShown['playlist'])->firstWhere('type', 'finance_balance');
        $this->assertNotNull($balanceSlide);
        $this->assertSame('-Rp 500.000', $balanceSlide['data']['primary']['formatted_closing_balance']);
        $this->assertArrayNotHasKey('previous', $balanceSlide['data']);

        // Delete removes summary and slide
        $this->actingAs($this->treasurer)
            ->delete(route('admin.finance.annual-summaries.destroy', $summary))
            ->assertRedirect(route('admin.finance.annual-summaries.index'));
        $this->assertDatabaseMissing('finance_annual_summaries', ['id' => $summary->id]);
    }

    public function test_rekap_saldo_slide_precedes_finance_summary_omits_previous_comparison_and_stays_independent(): void
    {
        $nowLocal = CarbonImmutable::now('Asia/Jakarta');
        $currentYear = (int) $nowLocal->format('Y');
        $currentMonth = (int) $nowLocal->format('n');
        $prevMonthDate = $nowLocal->subMonth();

        FinanceAnnualSummary::factory()->create([
            'mosque_id' => $this->mosque->id,
            'year' => (int) $prevMonthDate->format('Y'),
            'month' => (int) $prevMonthDate->format('n'),
            'title' => 'Rekap Bulan Lalu',
            'total_income' => '15000000.00',
            'total_expense' => '11000000.00',
            'closing_balance' => '40000000.00',
            'show_on_tv' => true,
        ]);

        FinanceAnnualSummary::factory()->create([
            'mosque_id' => $this->mosque->id,
            'year' => $currentYear,
            'month' => $currentMonth,
            'title' => 'Rekap Bulan Ini',
            'total_income' => '20000000.00',
            'total_expense' => '12000000.00',
            'closing_balance' => '99999999.00',
            'show_on_tv' => true,
        ]);

        // Record a new Buku Kas entry: must appear in finance_summary ONLY, never altering finance_balance
        $this->actingAs($this->treasurer)
            ->post(route('admin.finance.entries.store'), [
                'entry_type' => FinanceEntryType::Income->value,
                'amount' => 'Rp. 750.000',
                'occurred_at' => $nowLocal->format('Y-m-d\TH:i'),
                'description' => 'Infaq Jumat Berjamaah',
            ])
            ->assertRedirect(route('admin.finance.entries.index'));

        $payload = app(DisplaySnapshotService::class)->currentLivePayload($this->mosque);
        $playlist = collect($payload['playlist']);

        $summarySlide = $playlist->firstWhere('type', 'finance_summary');
        $balanceSlide = $playlist->firstWhere('type', 'finance_balance');
        $balanceIndex = $playlist->search(fn (array $slide): bool => ($slide['type'] ?? '') === 'finance_balance');
        $summaryIndex = $playlist->search(fn (array $slide): bool => ($slide['type'] ?? '') === 'finance_summary');

        $this->assertNotNull($summarySlide);
        $this->assertNotNull($balanceSlide);
        $this->assertIsInt($balanceIndex);
        $this->assertIsInt($summaryIndex);
        $this->assertLessThan($summaryIndex, $balanceIndex, 'Rekap Saldo must appear before Laporan Keuangan Masjid.');
        $this->assertSame('Rekap Saldo', $balanceSlide['title']);
        $this->assertSame('Infaq Jumat Berjamaah', $summarySlide['data']['income_entries'][0]['description']);

        $this->assertSame($currentYear, $balanceSlide['data']['primary']['year']);
        $this->assertSame($currentMonth, $balanceSlide['data']['primary']['month']);
        $this->assertTrue($balanceSlide['data']['primary']['is_current_month']);
        $this->assertSame('Rp 99.999.999', $balanceSlide['data']['primary']['formatted_closing_balance']);
        $this->assertSame('Rp 20.000.000', $balanceSlide['data']['primary']['formatted_income']);
        $this->assertSame('Rp 12.000.000', $balanceSlide['data']['primary']['formatted_expense']);

        $this->assertArrayNotHasKey('previous', $balanceSlide['data']);
        $this->assertStringNotContainsString('Rekap Bulan Lalu', (string) json_encode($balanceSlide));
    }

    public function test_prayer_settings_saves_unchecked_adhan_enabled_as_false(): void
    {
        $rule = PrayerRule::query()->firstOrCreate(
            ['mosque_id' => $this->mosque->id],
            PrayerRule::defaultAttributes()
        );

        $this->actingAs($this->superAdmin)
            ->put(route('admin.prayer.settings.update'), [
                'source' => 'khgt',
                'location_name' => 'Bantul',
                'latitude' => -7.8887136,
                'longitude' => 110.3375875,
                'timezone' => 'Asia/Jakarta',
                'hijri_rollover_policy' => 'after_maghrib',
                'adhan_fallback_minutes' => 4,
                'imsak_offset_minutes' => 10,
                'dhuha_offset_minutes' => 20,
                'friday_suppression_start' => '11:00',
                'friday_suppression_end' => '13:30',
                'pre_adhan_minutes' => ['subuh' => 10, 'dzuhur' => 10, 'ashar' => 10, 'maghrib' => 10, 'isya' => 10],
                'iqamah_minutes' => ['subuh' => 10, 'dzuhur' => 10, 'ashar' => 10, 'maghrib' => 10, 'isya' => 0],
                'dim_minutes' => ['subuh' => 12, 'dzuhur' => 12, 'ashar' => 12, 'maghrib' => 12, 'isya' => 12, 'jumuah' => 15],
                // adhan_enabled omitted (unchecked)
            ])
            ->assertRedirect();

        $this->assertFalse((bool) ($rule->fresh()->enabled_audio['adhan_enabled'] ?? true));
    }

    private function createUserWithRole(string $roleSlug): User
    {
        $user = User::factory()->create(['is_active' => true, 'locale' => 'id']);
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);

        return $user;
    }
}

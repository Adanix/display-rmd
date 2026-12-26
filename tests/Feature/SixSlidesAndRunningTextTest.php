<?php

namespace Tests\Feature;

use App\Enums\FinanceEntryType;
use App\Enums\KultumSlot;
use App\Models\DisplaySetting;
use App\Models\FridaySchedule;
use App\Models\FundAccount;
use App\Models\KultumSchedule;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\PhbiEvent;
use App\Models\Role;
use App\Models\RunningText;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceLedgerService;
use App\Services\Finance\FinanceReportService;
use Carbon\CarbonImmutable;
use Database\Seeders\DefaultFundAccountSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SixSlidesAndRunningTextTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        $this->admin = User::factory()->create(['is_active' => true, 'locale' => 'id']);
        $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->admin->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);
        app(DefaultFundAccountSeeder::class)->seedForMosque($this->mosque, $this->admin->id);
    }

    public function test_six_core_slides_resolve_in_exact_order_and_finance_shows_top_5_with_full_total(): void
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $ops = FundAccount::query()->forMosque($this->mosque->id)->where('code', 'KAS-OPS')->firstOrFail();
        $ledger = app(FinanceLedgerService::class);
        $reports = app(FinanceReportService::class);

        // 1. Friday Schedule (minimal fields: Tanggal, Imam & Khatib, Muadzin)
        $nextFriday = $today->dayOfWeekIso === CarbonImmutable::FRIDAY
            ? $today
            : $today->next(CarbonImmutable::FRIDAY);

        $this->actingAs($this->admin)
            ->post(route('admin.friday-schedules.store'), [
                'friday_date' => $nextFriday->format('Y-m-d'),
                'khatib_name' => 'Ust. Ahmad Khatib',
                'muadzin_name' => 'Sdr. Bilal Muadzin',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.friday-schedules.index'));

        $friday = FridaySchedule::query()->firstOrFail();
        $this->assertSame('Ust. Ahmad Khatib', $friday->imam_name);

        // 2. Finance: 7 posted income (100k each = 700k total) + 7 posted expense (50k each = 350k total) + 1 draft
        for ($i = 1; $i <= 7; $i++) {
            $inDraft = $ledger->createDraft($this->mosque, [
                'fund_account_id' => $ops->id,
                'entry_type' => FinanceEntryType::Income->value,
                'amount' => '100000',
                'occurred_at' => $today->startOfMonth()->addDays($i)->format('Y-m-d 09:00:00'),
                'description' => "Pemasukan ke-{$i}",
                'counterparty_label' => "Donatur Privat {$i}",
                'idempotency_key' => "in-{$i}",
            ], $this->admin);
            $ledger->postDraft($inDraft, $this->admin);

            $expDraft = $ledger->createDraft($this->mosque, [
                'fund_account_id' => $ops->id,
                'entry_type' => FinanceEntryType::Expense->value,
                'amount' => '50000',
                'occurred_at' => $today->startOfMonth()->addDays($i)->format('Y-m-d 10:00:00'),
                'description' => "Pengeluaran ke-{$i}",
                'idempotency_key' => "exp-{$i}",
            ], $this->admin);
            $ledger->postDraft($expDraft, $this->admin);
        }

        $ledger->createDraft($this->mosque, [
            'fund_account_id' => $ops->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '9999999',
            'occurred_at' => $today->format('Y-m-d 11:00:00'),
            'description' => 'Draf Tidak Boleh Tampil',
            'idempotency_key' => 'draft-hidden',
        ], $this->admin);

        $report = $reports->generateReport(
            $this->mosque,
            null,
            'monthly',
            'Desember 2026',
            $today->startOfMonth(),
            $today->endOfMonth(),
            $this->admin,
        );
        $reports->approveAndPublish($report, $this->admin);

        // 3. Kultum Malam Ahad
        KultumSchedule::query()->create([
            'mosque_id' => $this->mosque->id,
            'slot' => KultumSlot::MalamAhad,
            'schedule_date' => $today->addDays(3)->format('Y-m-d'),
            'speaker_name' => 'Ust. Penceramah Malam Ahad',
            'status' => 'published',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        // 4. Kultum Jumat Pagi
        KultumSchedule::query()->create([
            'mosque_id' => $this->mosque->id,
            'slot' => KultumSlot::JumatPagi,
            'schedule_date' => $today->addDays(2)->format('Y-m-d'),
            'speaker_name' => 'Ust. Penceramah Jumat Pagi',
            'status' => 'published',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        // 5. PHBI
        $phbi = PhbiEvent::query()->create([
            'mosque_id' => $this->mosque->id,
            'name' => 'Menuju Awal Ramadhan 1448 H',
            'slug' => 'awal-ramadhan-1448',
            'event_date' => $today->addDays(40)->format('Y-m-d'),
            'hijri_reference' => '1 Ramadhan 1448 H',
            'source' => 'khgt',
            'countdown_enabled' => true,
            'status' => 'published',
            'updated_by' => $this->admin->id,
        ]);

        // 6. Poster 16:9
        $poster = MediaAsset::query()->create([
            'mosque_id' => $this->mosque->id,
            'kind' => 'image',
            'title' => 'Poster 16:9 Kajian Akbar',
            'storage_disk' => 'local',
            'object_key' => 'private/poster16x9.png',
            'mime_type' => 'image/png',
            'size_bytes' => 2048,
            'width' => 1920,
            'height' => 1080,
            'checksum' => hash('sha256', 'poster-16-9'),
            'crop_mode' => 'contain',
            'show_in_gallery' => true,
            'status' => 'approved',
            'uploaded_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
        ]);

        $snap = app(DisplaySnapshotService::class)->publish($this->mosque, $this->admin);
        $playlist = $snap->payload['playlist'];

        // Verify exact 1..6 order
        $this->assertSame([
            'friday_schedule',
            'finance_summary',
            'kultum_malam_ahad',
            'kultum_jumat_pagi',
            'phbi_countdown',
            'gallery',
        ], array_column($playlist, 'type'));

        // Verify Finance slide shows ONLY top 5 latest rows + FULL period total + zero private donor leaks
        $financeData = $playlist[1]['data'];
        $this->assertCount(5, $financeData['income_entries']);
        $this->assertCount(5, $financeData['expense_entries']);
        $this->assertSame('Pemasukan ke-7', $financeData['income_entries'][0]['description']);
        $this->assertSame('Pemasukan ke-3', $financeData['income_entries'][4]['description']);
        $this->assertSame('Pengeluaran ke-7', $financeData['expense_entries'][0]['description']);
        $this->assertSame('Rp 700.000', $financeData['total_income']);
        $this->assertSame('Rp 350.000', $financeData['total_expense']);
        $this->assertSame('Rp 350.000', $financeData['closing_balance']);
        $this->assertStringNotContainsString('Donatur Privat', (string) json_encode($financeData));
        $this->assertStringNotContainsString('Draf Tidak Boleh Tampil', (string) json_encode($financeData));

        // Toggle Poster 16:9 off and back on via MediaController::toggleGallery
        $this->actingAs($this->admin)
            ->post(route('admin.media.toggle-gallery', $poster))
            ->assertRedirect();
        $typesAfterHidePoster = array_column(app(DisplaySnapshotService::class)->currentLivePayload($this->mosque)['playlist'], 'type');
        $this->assertNotContains('gallery', $typesAfterHidePoster);

        $this->actingAs($this->admin)
            ->post(route('admin.media.toggle-gallery', $poster))
            ->assertRedirect();
        $typesAfterShowPoster = array_column(app(DisplaySnapshotService::class)->currentLivePayload($this->mosque)['playlist'], 'type');
        $this->assertContains('gallery', $typesAfterShowPoster);

        // Toggle Kultum slide individually via Playlist toggle-slide
        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.toggle-slide'), [
                'slide_key' => 'kultum:malam_ahad',
                'visible' => '0',
            ])
            ->assertRedirect();
        $typesAfterHideKultum = array_column(app(DisplaySnapshotService::class)->currentLivePayload($this->mosque)['playlist'], 'type');
        $this->assertNotContains('kultum_malam_ahad', $typesAfterHideKultum);
        $this->assertContains('kultum_jumat_pagi', $typesAfterHideKultum);

        // Toggle PHBI via PhbiEventController::toggle
        $this->actingAs($this->admin)
            ->post(route('admin.phbi-events.toggle', $phbi))
            ->assertRedirect();
        $this->assertFalse($phbi->fresh()->countdown_enabled);
    }

    public function test_kultum_phbi_friday_and_running_text_full_crud_and_settings(): void
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();

        // Kultum CRUD (create, edit, duplicate check, delete)
        $this->actingAs($this->admin)
            ->post(route('admin.kultum-schedules.store'), [
                'slot' => KultumSlot::MalamAhad->value,
                'schedule_date' => $today->addDays(4)->format('Y-m-d'),
                'speaker_name' => 'Ust. Awal',
                'topic' => 'Akhlak Mulia',
                'status' => 'published',
            ])
            ->assertRedirect();

        $kultum = KultumSchedule::query()->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('admin.kultum-schedules.update', $kultum), [
                'slot' => KultumSlot::MalamAhad->value,
                'schedule_date' => $today->addDays(4)->format('Y-m-d'),
                'speaker_name' => 'Ust. Diubah',
                'topic' => 'Adab Bermasyarakat',
                'status' => 'published',
            ])
            ->assertRedirect();
        $this->assertSame('Ust. Diubah', $kultum->fresh()->speaker_name);

        $this->actingAs($this->admin)
            ->delete(route('admin.kultum-schedules.destroy', $kultum))
            ->assertRedirect();
        $this->assertDatabaseMissing('kultum_schedules', ['id' => $kultum->id]);

        // Friday schedule delete
        $friday = FridaySchedule::query()->create([
            'mosque_id' => $this->mosque->id,
            'friday_date' => $today->addDays(5)->format('Y-m-d'),
            'imam_name' => 'Ust. Hapus',
            'khatib_name' => 'Ust. Hapus',
            'muadzin_name' => 'Sdr. Hapus',
            'status' => 'published',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
        $this->actingAs($this->admin)
            ->delete(route('admin.friday-schedules.destroy', $friday))
            ->assertRedirect();
        $this->assertDatabaseMissing('friday_schedules', ['id' => $friday->id]);

        // PHBI create, edit, delete
        $this->actingAs($this->admin)
            ->post(route('admin.phbi-events.store'), [
                'name' => 'Isra Miraj 1448 H',
                'event_date' => $today->addDays(25)->format('Y-m-d'),
                'hijri_reference' => '27 Rajab 1448 H',
                'source' => 'khgt',
                'countdown_enabled' => '1',
            ])
            ->assertRedirect();

        $phbi = PhbiEvent::query()->firstOrFail();
        $this->actingAs($this->admin)
            ->put(route('admin.phbi-events.update', $phbi), [
                'name' => 'Peringatan Isra Miraj 1448 H',
                'event_date' => $today->addDays(26)->format('Y-m-d'),
                'hijri_reference' => '27 Rajab 1448 H',
                'source' => 'manual',
                'status' => 'published',
                'countdown_enabled' => '1',
            ])
            ->assertRedirect();
        $this->assertSame('Peringatan Isra Miraj 1448 H', $phbi->fresh()->name);

        $this->actingAs($this->admin)
            ->delete(route('admin.phbi-events.destroy', $phbi))
            ->assertRedirect();
        $this->assertDatabaseMissing('phbi_events', ['id' => $phbi->id]);

        // Running Text full CRUD + speed/pause/separator/font_scale settings
        $this->actingAs($this->admin)
            ->put(route('admin.display.settings.update'), [
                'default_slide_duration_seconds' => 25,
                'ticker_speed_px_per_sec' => 95,
                'ticker_pause_seconds' => 4,
                'ticker_static_interval_seconds' => 15,
                'ticker_separator' => '✦',
                'ticker_font_scale' => 'lg',
                'display_language' => 'id',
                'show_ticker' => '1',
            ])
            ->assertRedirect();

        $setting = DisplaySetting::query()->where('mosque_id', $this->mosque->id)->firstOrFail();
        $this->assertSame(95, $setting->settings['ticker_speed_px_per_sec']);
        $this->assertSame(4, $setting->settings['ticker_pause_seconds']);
        $this->assertSame('✦', $setting->settings['ticker_separator']);
        $this->assertSame('lg', $setting->settings['ticker_font_scale']);

        $this->actingAs($this->admin)
            ->post(route('admin.display.running-texts.store'), [
                'text' => 'Pesan Pertama',
                'priority' => 10,
                'enabled' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('admin.display.running-texts.store'), [
                'text' => 'Pesan Kedua',
                'priority' => 5,
                'enabled' => '1',
            ])
            ->assertRedirect();

        $rt1 = RunningText::query()->where('text', 'Pesan Pertama')->firstOrFail();
        $rt2 = RunningText::query()->where('text', 'Pesan Kedua')->firstOrFail();

        // Edit running text
        $this->actingAs($this->admin)
            ->put(route('admin.display.running-texts.update', $rt1), [
                'text' => 'Pesan Pertama Diedit',
                'priority' => 20,
                'enabled' => '1',
            ])
            ->assertRedirect();
        $this->assertSame('Pesan Pertama Diedit', $rt1->fresh()->text);

        // Reorder: move rt2 up -> becomes position 1
        $this->actingAs($this->admin)
            ->post(route('admin.display.running-texts.reorder', $rt2), ['direction' => 'up'])
            ->assertRedirect();
        $this->assertSame(1, $rt2->fresh()->position);
        $this->assertSame(2, $rt1->fresh()->position);

        // Toggle off rt2
        $this->actingAs($this->admin)
            ->post(route('admin.display.running-texts.toggle', $rt2))
            ->assertRedirect();
        $this->assertFalse($rt2->fresh()->enabled);

        // Live payload should contain only active rt1
        $liveRt = app(DisplaySnapshotService::class)->currentLivePayload($this->mosque)['running_text'];
        $this->assertCount(1, $liveRt);
        $this->assertSame('Pesan Pertama Diedit', $liveRt[0]['text']);

        // Delete rt2
        $this->actingAs($this->admin)
            ->delete(route('admin.display.running-texts.destroy', $rt2))
            ->assertRedirect();
        $this->assertDatabaseMissing('running_texts', ['id' => $rt2->id]);
    }
}

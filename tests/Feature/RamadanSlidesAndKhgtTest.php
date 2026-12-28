<?php

namespace Tests\Feature;

use App\Enums\RamadanActivityType;
use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\PrayerSchedule;
use App\Models\RamadanActivity;
use App\Models\RamadanSeason;
use App\Models\Role;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Display\PlaylistResolver;
use App\Services\Display\SlideCatalogService;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RamadanSlidesAndKhgtTest extends TestCase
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
    }

    public function test_khgt_annual_calendar_sync_detects_exact_29_and_30_day_ramadan_durations_and_renders_matching_crud_inputs(): void
    {
        $fixture2027 = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_calendar_annual_2027_ramadan_sample.json')), true);
        $fixture2026 = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_calendar_annual_2026_ramadan_sample.json')), true);

        Http::fake([
            '*/api/calendar/2027' => Http::response($fixture2027, 200),
            '*/api/calendar/2026' => Http::response($fixture2026, 200),
        ]);

        // 1. Sync Ramadhan 1448 H (KHGT = 29 hari: 8 Feb 2027 – 8 Mar 2027, Idul Fitri 9 Mar 2027)
        $this->actingAs($this->admin)
            ->post(route('admin.ramadan.seasons.sync-khgt'), [
                'hijri_year' => 1448,
                'status' => 'published',
            ])
            ->assertRedirect();

        $season1448 = RamadanSeason::query()->forMosque($this->mosque->id)->where('hijri_year', 1448)->firstOrFail();
        $this->assertSame(29, $season1448->duration_days);
        $this->assertSame('khgt', $season1448->calendar_source);
        $this->assertSame('2027-02-08', $season1448->starts_on->format('Y-m-d'));
        $this->assertSame('2027-03-08', $season1448->ends_on->format('Y-m-d'));
        $this->assertSame('2027-03-09', $season1448->eid_fitri_date->format('Y-m-d'));

        // CRUD Tarawih tab must render EXACTLY 29 rows (no row 30) and omit removed Ramadan tabs/links
        $this->actingAs($this->admin)
            ->get(route('admin.ramadan.index', ['season' => $season1448->id, 'tab' => 'tarawih']))
            ->assertOk()
            ->assertSee('data-tarawih-row="1"', false)
            ->assertSee('data-tarawih-row="29"', false)
            ->assertDontSee('data-tarawih-row="30"', false)
            ->assertDontSee('Kegiatan Lainnya')
            ->assertDontSee('Lihat Keuangan Ramadhan');

        // CRUD Kuliah Subuh tab must render EXACTLY 29 rows
        $this->actingAs($this->admin)
            ->get(route('admin.ramadan.index', ['season' => $season1448->id, 'tab' => 'kuliah_subuh']))
            ->assertOk()
            ->assertSee('data-subuh-row="29"', false)
            ->assertDontSee('data-subuh-row="30"', false);

        // CRUD Buka Bersama Jumat tab must render EXACTLY the 4 Fridays of Ramadhan 1448 H
        $this->actingAs($this->admin)
            ->get(route('admin.ramadan.index', ['season' => $season1448->id, 'tab' => 'buka_bersama']))
            ->assertOk()
            ->assertSee('data-buka-row="2027-02-12"', false)
            ->assertSee('data-buka-row="2027-02-19"', false)
            ->assertSee('data-buka-row="2027-02-26"', false)
            ->assertSee('data-buka-row="2027-03-05"', false);

        // 2. Sync Ramadhan 1447 H (KHGT = 30 hari: 18 Feb 2026 – 19 Mar 2026)
        $this->actingAs($this->admin)
            ->post(route('admin.ramadan.seasons.sync-khgt'), [
                'hijri_year' => 1447,
                'status' => 'draft',
            ])
            ->assertRedirect();

        $season1447 = RamadanSeason::query()->forMosque($this->mosque->id)->where('hijri_year', 1447)->firstOrFail();
        $this->assertSame(30, $season1447->duration_days);

        $this->actingAs($this->admin)
            ->get(route('admin.ramadan.index', ['season' => $season1447->id, 'tab' => 'tarawih']))
            ->assertOk()
            ->assertSee('data-tarawih-row="30"', false);
    }

    public function test_ramadan_slides_h7_window_post_prayer_auto_rollover_and_hide_show_controls(): void
    {
        $season = RamadanSeason::query()->create([
            'mosque_id' => $this->mosque->id,
            'hijri_year' => 1448,
            'starts_on' => '2027-02-08',
            'ends_on' => '2027-03-08',
            'eid_fitri_date' => '2027-03-09',
            'duration_days' => 29,
            'calendar_source' => 'khgt',
            'pre_ramadan_display_days' => 7,
            'force_show_now' => false,
            'tarawih_use_prayer_schedule' => true,
            'tarawih_after_isya_minutes' => 90,
            'tarawih_switch_time' => '21:00',
            'kuliah_subuh_switch_time' => '06:15',
            'buka_bersama_switch_time' => '18:30',
            'status' => 'published',
        ]);

        // Bulk save Tarawih nights 1..3
        $this->actingAs($this->admin)
            ->put(route('admin.ramadan.tarawih.save', $season), [
                'tarawih_use_prayer_schedule' => '1',
                'tarawih_after_isya_minutes' => 90,
                'tarawih_switch_time' => '21:00',
                'rows' => [
                    1 => ['speaker_name' => 'Ust. Tarawih Malam Satu', 'topic' => 'Keutamaan Puasa'],
                    2 => ['speaker_name' => 'Ust. Tarawih Malam Dua', 'topic' => 'Tadarus Al-Quran'],
                    3 => ['speaker_name' => 'Ust. Tarawih Malam Tiga', 'topic' => 'Akhlak Mulia'],
                ],
            ])
            ->assertRedirect();

        // Bulk save Kuliah Subuh + MC Subuh days 1..2
        $this->actingAs($this->admin)
            ->put(route('admin.ramadan.kuliah-subuh.save', $season), [
                'kuliah_subuh_switch_time' => '06:15',
                'rows' => [
                    1 => ['speaker_name' => 'Ust. Subuh Hari Satu', 'mc_name' => 'Sdr. MC Subuh Satu', 'topic' => 'Dzikir Pagi'],
                    2 => ['speaker_name' => 'Ust. Subuh Hari Dua', 'mc_name' => 'Sdr. MC Subuh Dua', 'topic' => 'Sedekah Subuh'],
                ],
            ])
            ->assertRedirect();

        // Bulk save Buka Bersama Jumat + MC
        $this->actingAs($this->admin)
            ->put(route('admin.ramadan.buka-bersama.save', $season), [
                'buka_bersama_switch_time' => '18:30',
                'rows' => [
                    '2027-02-12' => [
                        'title' => 'Buka Bersama Jumat Pertama',
                        'speaker_name' => 'Ust. Buka Jumat Satu',
                        'mc_name' => 'Sdr. MC Buka Satu',
                        'start_time' => '16:30',
                        'venue' => 'Serambi Masjid',
                    ],
                    '2027-02-19' => [
                        'title' => 'Buka Bersama Jumat Kedua',
                        'speaker_name' => 'Ust. Buka Jumat Dua',
                        'mc_name' => 'Sdr. MC Buka Dua',
                        'start_time' => '16:30',
                        'venue' => 'Serambi Masjid',
                    ],
                ],
            ])
            ->assertRedirect();

        // Verify Malam 1 Tarawih date follows Hijri convention (evening before 1 Ramadhan = 2027-02-07)
        $malam1 = RamadanActivity::query()
            ->where('ramadan_season_id', $season->id)
            ->where('activity_type', RamadanActivityType::Tarawih->value)
            ->where('ramadan_day', 1)
            ->firstOrFail();
        $this->assertSame('2027-02-07', $malam1->date->format('Y-m-d'));

        // Seed verified prayer schedule for 2027-02-07 (Isya 19:10 -> switch at 20:40 WIB)
        $isyaUtc = CarbonImmutable::parse('2027-02-07 19:10:00', 'Asia/Jakarta')->utc();
        PrayerSchedule::query()->create([
            'mosque_id' => $this->mosque->id,
            'local_date' => '2027-02-07',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'source_version' => 1,
            'imsak_time' => '04:05',
            'subuh_time' => '04:15',
            'syuruq_time' => '05:30',
            'dhuha_time' => '05:55',
            'dzuhur_time' => '11:55',
            'ashar_time' => '15:10',
            'maghrib_time' => '18:05',
            'isya_time' => '19:10',
            'isya_at_utc' => $isyaUtc,
            'verification_status' => 'verified',
            'checksum' => hash('sha256', 'test-isya-2027-02-07'),
            'fetched_at' => now()->utc(),
            'verified_at' => now()->utc(),
            'is_current' => true,
        ]);

        $resolver = app(PlaylistResolver::class);
        $settings = DisplaySetting::defaultSettings();

        // H-10 before Ramadan (2027-01-29): MUST NOT appear yet
        $h10Slides = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-01-29 10:00:00', 'Asia/Jakarta')->utc());
        $this->assertNotContains('ramadan_tarawih', array_column($h10Slides, 'type'));
        $this->assertNotContains('ramadan_kuliah_subuh', array_column($h10Slides, 'type'));
        $this->assertNotContains('ramadan_buka_bersama', array_column($h10Slides, 'type'));

        // H-7 before Ramadan (2027-02-01): ALL 3 Ramadan slides MUST appear
        $h7Slides = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-02-01 10:00:00', 'Asia/Jakarta')->utc());
        $this->assertContains('ramadan_tarawih', array_column($h7Slides, 'type'));
        $this->assertContains('ramadan_kuliah_subuh', array_column($h7Slides, 'type'));
        $this->assertContains('ramadan_buka_bersama', array_column($h7Slides, 'type'));

        // Before Tarawih finishes (2027-02-07 20:15 WIB < 20:40 WIB): highlight = Malam 1
        $beforeTarawihEnd = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-02-07 20:15:00', 'Asia/Jakarta')->utc());
        $tarawihBefore = collect($beforeTarawihEnd)->firstWhere('type', 'ramadan_tarawih');
        $this->assertSame('Ust. Tarawih Malam Satu', $tarawihBefore['data']['entries'][0]['speaker_name']);
        $this->assertSame('Ust. Tarawih Malam Dua', $tarawihBefore['data']['entries'][1]['speaker_name']);

        // After Tarawih finishes (2027-02-07 20:45 WIB > 20:40 WIB): highlight automatically switches to Malam 2!
        $afterTarawihEnd = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-02-07 20:45:00', 'Asia/Jakarta')->utc());
        $tarawihAfter = collect($afterTarawihEnd)->firstWhere('type', 'ramadan_tarawih');
        $this->assertSame('Ust. Tarawih Malam Dua', $tarawihAfter['data']['entries'][0]['speaker_name']);
        $this->assertSame('Ust. Tarawih Malam Tiga', $tarawihAfter['data']['entries'][1]['speaker_name']);

        // Kuliah Subuh before 06:15 WIB (2027-02-08 05:30 WIB): Hari 1 + MC Subuh Satu
        $beforeSubuhEnd = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-02-08 05:30:00', 'Asia/Jakarta')->utc());
        $subuhBefore = collect($beforeSubuhEnd)->firstWhere('type', 'ramadan_kuliah_subuh');
        $this->assertSame('Ust. Subuh Hari Satu', $subuhBefore['data']['entries'][0]['speaker_name']);
        $this->assertSame('Sdr. MC Subuh Satu', $subuhBefore['data']['entries'][0]['mc_name']);

        // Kuliah Subuh after 06:15 WIB (2027-02-08 06:20 WIB): automatically advances to Hari 2 + MC Subuh Dua
        $afterSubuhEnd = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-02-08 06:20:00', 'Asia/Jakarta')->utc());
        $subuhAfter = collect($afterSubuhEnd)->firstWhere('type', 'ramadan_kuliah_subuh');
        $this->assertSame('Ust. Subuh Hari Dua', $subuhAfter['data']['entries'][0]['speaker_name']);
        $this->assertSame('Sdr. MC Subuh Dua', $subuhAfter['data']['entries'][0]['mc_name']);

        // Buka Bersama Jumat before 18:30 WIB -> Jumat 1 + MC; after 18:30 WIB -> Jumat 2 + MC
        $beforeBukaEnd = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-02-12 17:30:00', 'Asia/Jakarta')->utc());
        $bukaBefore = collect($beforeBukaEnd)->firstWhere('type', 'ramadan_buka_bersama');
        $this->assertSame('Ust. Buka Jumat Satu', $bukaBefore['data']['entries'][0]['speaker_name']);
        $this->assertSame('Sdr. MC Buka Satu', $bukaBefore['data']['entries'][0]['mc_name']);

        $afterBukaEnd = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-02-12 18:35:00', 'Asia/Jakarta')->utc());
        $bukaAfter = collect($afterBukaEnd)->firstWhere('type', 'ramadan_buka_bersama');
        $this->assertSame('Ust. Buka Jumat Dua', $bukaAfter['data']['entries'][0]['speaker_name']);
        $this->assertSame('Sdr. MC Buka Dua', $bukaAfter['data']['entries'][0]['mc_name']);

        // After Ramadan ends (1 Syawal = 2027-03-09): Ramadan slides auto-expire
        $afterRamadan = $resolver->resolve($this->mosque, $settings, CarbonImmutable::parse('2027-03-09 08:00:00', 'Asia/Jakarta')->utc());
        $this->assertNotContains('ramadan_tarawih', array_column($afterRamadan, 'type'));
        $this->assertNotContains('ramadan_kuliah_subuh', array_column($afterRamadan, 'type'));
        $this->assertNotContains('ramadan_buka_bersama', array_column($afterRamadan, 'type'));

        // Slide Visibility Controls: hide via slide type toggle & individual toggle-slide
        app(Clock::class)->freezeAt(CarbonImmutable::parse('2027-02-05 10:00:00', 'Asia/Jakarta')->utc());
        $snapshots = app(DisplaySnapshotService::class);
        $snapshots->publish($this->mosque, $this->admin);

        // Hide ramadan_tarawih by type
        $this->actingAs($this->admin)
            ->put(route('admin.display.playlist.types.update'), [
                'single_type' => 'ramadan_tarawih',
                'enabled' => '0',
            ])
            ->assertRedirect();

        $afterHideTarawih = array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type');
        $this->assertNotContains('ramadan_tarawih', $afterHideTarawih);
        $this->assertContains('ramadan_kuliah_subuh', $afterHideTarawih);

        // Hide ramadan_kuliah_subuh individually via slide_key
        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.toggle-slide'), [
                'slide_key' => 'ramadan_kuliah_subuh:'.$season->id,
                'visible' => '0',
            ])
            ->assertRedirect();

        $afterHideSubuh = array_column($snapshots->currentLivePayload($this->mosque)['playlist'], 'type');
        $this->assertNotContains('ramadan_kuliah_subuh', $afterHideSubuh);
        $this->assertContains('ramadan_buka_bersama', $afterHideSubuh);

        // Show both again & verify catalog lists all 3 cleanly
        $this->actingAs($this->admin)
            ->put(route('admin.display.playlist.types.update'), [
                'single_type' => 'ramadan_tarawih',
                'enabled' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('admin.display.playlist.toggle-slide'), [
                'slide_key' => 'ramadan_kuliah_subuh:'.$season->id,
                'visible' => '1',
            ])
            ->assertRedirect();

        $catalog = app(SlideCatalogService::class)->buildCatalog(
            $this->mosque,
            $this->mosque->displaySetting()->first()->settings,
            app(Clock::class)->now(),
            $resolver,
        );
        $catalogKeys = array_column($catalog['slides'], 'slide_key');
        $this->assertContains('ramadan_tarawih:'.$season->id, $catalogKeys);
        $this->assertContains('ramadan_kuliah_subuh:'.$season->id, $catalogKeys);
        $this->assertContains('ramadan_buka_bersama:'.$season->id, $catalogKeys);

        app(Clock::class)->freezeAt(null);
    }
}

<?php

namespace Tests\Feature\Prayer;

use App\Models\IntegrationSyncLog;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\PrayerSchedule;
use App\Services\Display\DisplaySnapshotService;
use Carbon\CarbonImmutable;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KhgtDailyAutoSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_public_display_polling_automatically_syncs_khgt_once_per_day_and_resyncs_on_next_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 08:00:00', 'Asia/Jakarta'));

        config()->set('masjid.khgt.auto_sync_enabled', true);
        config()->set('masjid.khgt.max_retries', 1);

        $mosque = $this->createKhgtMosque();
        app(DisplaySnapshotService::class)->publish($mosque);

        $schedulesFixture = $this->loadJsonFixture('khgt_schedules_sample.json');
        $todayCalFixture = $this->loadJsonFixture('khgt_calendar_today_sample.json');

        $scheduleCalls = 0;
        Http::fake(function (Request $request) use ($schedulesFixture, $todayCalFixture, &$scheduleCalls) {
            if (str_contains($request->url(), '/api/schedules')) {
                $scheduleCalls++;

                return Http::response($schedulesFixture, 200);
            }
            if (str_contains($request->url(), '/api/calendar/today')) {
                return Http::response($todayCalFixture, 200);
            }

            return Http::response(['success' => true, 'data' => []], 200);
        });

        // First live poll on Day 1 triggers post-response KHGT sync automatically
        $this->getJson('/display/snapshot')->assertOk();

        $this->assertSame(1, $scheduleCalls);
        $this->assertDatabaseHas('prayer_schedules', [
            'mosque_id' => $mosque->id,
            'local_date' => '2026-12-17 00:00:00',
            'source' => 'khgt',
            'syuruq_time' => '05:15',
            'dhuha_time' => '05:42',
            'is_current' => true,
        ]);
        $this->assertSame(1, IntegrationSyncLog::query()
            ->where('mosque_id', $mosque->id)
            ->where('provider', 'khgt')
            ->where('operation', 'schedules.range')
            ->where('status', 'success')
            ->count());

        // Subsequent polls on the same day do NOT re-call KHGT API
        $this->getJson('/display/version')->assertOk();
        $this->getJson('/display/snapshot')->assertOk();
        $this->assertSame(1, $scheduleCalls);

        // Even after cache flush, DB sync log for today prevents duplicate sync
        Cache::flush();
        $this->getJson('/display/version')->assertOk();
        $this->assertSame(1, $scheduleCalls);

        // Next local day after midnight -> automatically syncs again for the new day
        $this->travelTo(CarbonImmutable::parse('2026-12-18 00:05:00', 'Asia/Jakarta'));
        $this->getJson('/display/version')->assertOk();
        $this->assertSame(2, $scheduleCalls);
    }

    public function test_auto_sync_applies_cooldown_on_failure_and_preserves_existing_schedule(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 08:00:00', 'Asia/Jakarta'));

        config()->set('masjid.khgt.auto_sync_enabled', true);
        config()->set('masjid.khgt.auto_sync_retry_minutes', 15);
        config()->set('masjid.khgt.max_retries', 1);

        $mosque = $this->createKhgtMosque();

        PrayerSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'local_date' => '2026-12-17',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'source_version' => 1,
            'source_reference' => 'api-khgt.muhammadiyah.or.id',
            'imsak_time' => '03:52',
            'subuh_time' => '04:02',
            'syuruq_time' => '05:15',
            'dhuha_time' => '05:42',
            'dzuhur_time' => '11:36',
            'ashar_time' => '15:04',
            'maghrib_time' => '17:55',
            'isya_time' => '19:10',
            'subuh_at_utc' => CarbonImmutable::parse('2026-12-17 04:02:00', 'Asia/Jakarta')->utc(),
            'dzuhur_at_utc' => CarbonImmutable::parse('2026-12-17 11:36:00', 'Asia/Jakarta')->utc(),
            'ashar_at_utc' => CarbonImmutable::parse('2026-12-17 15:04:00', 'Asia/Jakarta')->utc(),
            'maghrib_at_utc' => CarbonImmutable::parse('2026-12-17 17:55:00', 'Asia/Jakarta')->utc(),
            'isya_at_utc' => CarbonImmutable::parse('2026-12-17 19:10:00', 'Asia/Jakarta')->utc(),
            'verification_status' => 'verified',
            'checksum' => hash('sha256', 'seed'),
            'fetched_at' => now()->utc(),
            'verified_at' => now()->utc(),
            'is_manual_override' => false,
            'is_current' => true,
        ]);

        app(DisplaySnapshotService::class)->publish($mosque);

        $schedulesFixture = $this->loadJsonFixture('khgt_schedules_sample.json');
        $todayCalFixture = $this->loadJsonFixture('khgt_calendar_today_sample.json');
        $shouldFail = true;
        $scheduleCalls = 0;

        Http::fake(function (Request $request) use ($schedulesFixture, $todayCalFixture, &$shouldFail, &$scheduleCalls) {
            if (str_contains($request->url(), '/api/schedules')) {
                $scheduleCalls++;

                return $shouldFail
                    ? Http::response(['success' => false], 500)
                    : Http::response($schedulesFixture, 200);
            }
            if (str_contains($request->url(), '/api/calendar/today')) {
                return Http::response($todayCalFixture, 200);
            }

            return Http::response(['success' => true, 'data' => []], 200);
        });

        // First attempt fails -> retains existing schedule and sets 15-minute cooldown
        $this->getJson('/display/snapshot')
            ->assertOk()
            ->assertJsonPath('prayer_schedule.times.subuh', '04:02');
        $this->assertSame(1, $scheduleCalls);

        // Within cooldown window (2 minutes later) -> no duplicate KHGT call
        $this->travel(2)->minutes();
        $this->getJson('/display/snapshot')->assertOk();
        $this->assertSame(1, $scheduleCalls);

        // After cooldown expires (16 minutes later) -> retries and succeeds
        $shouldFail = false;
        $this->travel(16)->minutes();
        $this->getJson('/display/snapshot')->assertOk();
        $this->assertSame(2, $scheduleCalls);
        $this->assertSame(1, IntegrationSyncLog::query()
            ->where('mosque_id', $mosque->id)
            ->where('provider', 'khgt')
            ->where('operation', 'schedules.range')
            ->where('status', 'success')
            ->count());
    }

    public function test_manual_source_mosque_is_skipped_by_auto_sync(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 08:00:00', 'Asia/Jakarta'));
        config()->set('masjid.khgt.auto_sync_enabled', true);

        $mosque = $this->createKhgtMosque(source: 'manual');
        app(DisplaySnapshotService::class)->publish($mosque);

        Http::fake();

        $this->getJson('/display/snapshot')->assertOk();
        $this->getJson('/display/version')->assertOk();

        Http::assertNothingSent();
    }

    public function test_artisan_command_syncs_khgt_synchronously_with_if_due_and_force_flags(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 00:05:00', 'Asia/Jakarta'));
        config()->set('masjid.khgt.max_retries', 1);

        $mosque = $this->createKhgtMosque();
        $schedulesFixture = $this->loadJsonFixture('khgt_schedules_sample.json');
        $todayCalFixture = $this->loadJsonFixture('khgt_calendar_today_sample.json');

        $scheduleCalls = 0;
        Http::fake(function (Request $request) use ($schedulesFixture, $todayCalFixture, &$scheduleCalls) {
            if (str_contains($request->url(), '/api/schedules')) {
                $scheduleCalls++;

                return Http::response($schedulesFixture, 200);
            }
            if (str_contains($request->url(), '/api/calendar/today')) {
                return Http::response($todayCalFixture, 200);
            }

            return Http::response(['success' => true, 'data' => []], 200);
        });

        // First scheduled --if-due run syncs immediately
        $this->artisan('masjid:sync-prayer-schedules', ['--if-due' => true, '--mosque' => $mosque->id])
            ->assertSuccessful();
        $this->assertSame(1, $scheduleCalls);

        // Second --if-due run on the same day skips cleanly
        $this->artisan('masjid:sync-prayer-schedules', ['--if-due' => true, '--mosque' => $mosque->id])
            ->assertSuccessful();
        $this->assertSame(1, $scheduleCalls);

        // --force overrides the daily guard
        $this->artisan('masjid:sync-prayer-schedules', ['--if-due' => true, '--force' => true, '--mosque' => $mosque->id])
            ->assertSuccessful();
        $this->assertSame(2, $scheduleCalls);
    }

    public function test_calendar_failure_does_not_lock_out_retry_when_schedules_succeed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-02 08:00:00', 'Asia/Jakarta'));

        config()->set('masjid.khgt.auto_sync_enabled', true);
        config()->set('masjid.khgt.auto_sync_retry_minutes', 15);
        config()->set('masjid.khgt.max_retries', 1);

        $mosque = $this->createKhgtMosque();
        app(DisplaySnapshotService::class)->publish($mosque);

        $schedulesFixture = $this->loadJsonFixture('khgt_schedules_sample.json');
        $scheduleCalls = 0;
        $calendarShouldFail = true;

        Http::fake(function (Request $request) use ($schedulesFixture, &$scheduleCalls, &$calendarShouldFail) {
            if (str_contains($request->url(), '/api/schedules')) {
                $scheduleCalls++;

                return Http::response($schedulesFixture, 200);
            }

            if ($calendarShouldFail) {
                return Http::response(['success' => false, 'message' => 'Data untuk tanggal tersebut tidak tersedia'], 404);
            }

            if (str_ends_with($request->url(), '/api/calendar/2026')) {
                return Http::response([
                    'success' => true,
                    'data' => [
                        [
                            'hijri_month' => 'Rajab',
                            'hijri_month_name' => 'Rajab',
                            'hijri_year' => 1448,
                            'calendar_mode' => 'khgt_default',
                            'source' => 'official_database',
                            'days' => [
                                ['gregorian_date' => 2, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 24, 'pasaran' => 'Wage'],
                                ['gregorian_date' => 3, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 25, 'pasaran' => 'Kliwon'],
                            ],
                        ],
                    ],
                ], 200);
            }

            return Http::response(['success' => true, 'data' => []], 200);
        });

        // First poll: schedules succeed, calendar fails -> cooldown set, NOT locked out for 24h
        $this->getJson('/display/snapshot')->assertOk();
        $this->assertSame(1, $scheduleCalls);
        $this->assertDatabaseMissing('calendar_days', [
            'mosque_id' => $mosque->id,
            'gregorian_date' => '2027-01-02 00:00:00',
        ]);

        // After cooldown expires (16 minutes later): retries calendar ONLY without re-fetching schedules
        $calendarShouldFail = false;
        $this->travel(16)->minutes();
        $this->getJson('/display/version')->assertOk();

        $this->assertSame(1, $scheduleCalls);
        $this->assertDatabaseHas('calendar_days', [
            'mosque_id' => $mosque->id,
            'gregorian_date' => '2027-01-02 00:00:00',
            'hijri_date' => '24 Rajab 1448 H',
        ]);

        // Once both schedule & calendar succeeded, further polls do not re-sync today
        $this->getJson('/display/snapshot')
            ->assertOk()
            ->assertJsonPath('calendar.hijri_date', '24 Rajab 1448 H')
            ->assertJsonPath('calendar.hijri_date_after_maghrib', '25 Rajab 1448 H');
        $this->assertSame(1, $scheduleCalls);
    }

    private function createKhgtMosque(string $source = 'khgt'): Mosque
    {
        $mosque = Mosque::factory()->create([
            'is_active' => true,
            'name' => "Masjid Ad-Da'wah Pepe Tegal",
            'timezone' => 'Asia/Jakarta',
            'latitude' => -7.8887136,
            'longitude' => 110.3375875,
            'calendar_policy' => $source === 'manual' ? 'manual' : 'khgt',
        ]);

        PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'source' => $source,
            'timezone' => 'Asia/Jakarta',
            'location_name' => 'Pepe Tegal, Trirenggo, Bantul',
            'latitude' => -7.8887136,
            'longitude' => 110.3375875,
        ]));

        return $mosque->fresh('prayerRule');
    }

    /**
     * @return array<string, mixed>
     */
    private function loadJsonFixture(string $filename): array
    {
        $path = base_path('tests/Fixtures/'.$filename);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }
}

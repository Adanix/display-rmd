<?php

namespace Tests\Unit\Services;

use App\Enums\PrayerDisplayState;
use App\Models\CalendarDay;
use App\Models\FridaySchedule;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\PrayerSchedule;
use App\Models\User;
use App\Services\Prayer\CalendarService;
use App\Services\Prayer\PrayerModeResolver;
use App\Services\Prayer\PrayerScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class PrayerModeResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_khgt_captured_fixture_normalizes_all_eight_times_and_protects_verified_data_from_malformed_payload(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        $rule = PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'latitude' => -7.7956,
            'longitude' => 110.3695,
            'timezone' => 'Asia/Jakarta',
        ]));

        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_schedules_sample.json')), true);
        $service = app(PrayerScheduleService::class);

        $result = $service->persistNormalizedKhgtPayload($mosque, $rule, $fixture);

        $this->assertSame(3, $result['synced']);
        $this->assertSame(0, $result['skipped']);

        $day = PrayerSchedule::query()
            ->forMosque($mosque->id)
            ->whereDate('local_date', '2026-12-17')
            ->currentVerified()
            ->firstOrFail();

        $this->assertSame('03:52', $day->imsak_time);
        $this->assertSame('04:02', $day->subuh_time);
        $this->assertSame('05:15', $day->syuruq_time);
        $this->assertSame('05:42', $day->dhuha_time);
        $this->assertSame('11:36', $day->dzuhur_time);
        $this->assertSame('15:04', $day->ashar_time);
        $this->assertSame('17:55', $day->maghrib_time);
        $this->assertSame('19:10', $day->isya_time);

        // Malformed / non-monotonic payload must be rejected without wiping the verified schedule
        $malformed = [
            'success' => true,
            'data' => [[
                'tanggal' => '2026-12-17',
                'jadwal' => [
                    'imsak' => '05:00',
                    'shubuh' => '04:02',
                    'terbit' => '05:15',
                    'dhuha' => '05:42',
                    'dhuhur' => '11:36',
                    'ashar' => '15:04',
                    'magrib' => '17:55',
                    'isya' => '19:10',
                ],
            ]],
        ];

        $this->expectException(InvalidArgumentException::class);
        try {
            $service->persistNormalizedKhgtPayload($mosque, $rule, $malformed);
        } finally {
            $stillVerified = PrayerSchedule::query()
                ->forMosque($mosque->id)
                ->whereDate('local_date', '2026-12-17')
                ->currentVerified()
                ->first();
            $this->assertNotNull($stillVerified);
            $this->assertSame('04:02', $stillVerified->subuh_time);
        }
    }

    public function test_resolver_targets_only_obligatory_prayers_and_transitions_through_all_worship_modes(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        $rule = PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
        ]));

        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_schedules_sample.json')), true);
        app(PrayerScheduleService::class)->persistNormalizedKhgtPayload($mosque, $rule, $fixture);

        $today = PrayerSchedule::query()->forMosque($mosque->id)->whereDate('local_date', '2026-12-17')->currentVerified()->firstOrFail();
        $tomorrow = PrayerSchedule::query()->forMosque($mosque->id)->whereDate('local_date', '2026-12-18')->currentVerified()->firstOrFail();
        $resolver = app(PrayerModeResolver::class);

        // At 05:00 WIB (before Syuruq 05:15 and Dhuha 05:42): next obligatory must be Dzuhur, NEVER Syuruq/Dhuha!
        $normalState = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 05:00:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::Normal->value, $normalState['state']);
        $this->assertSame('dzuhur', $normalState['next_prayer']);

        // Pre-Adhan (Maghrib is 17:55, lead is 10m -> 17:45..17:54:59)
        $pre = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 17:48:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::PreAdhan->value, $pre['state']);
        $this->assertSame('maghrib', $pre['active_prayer']);

        // Adhan (17:55..17:58:59 with 4m fallback)
        $adhan = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 17:56:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::Adhan->value, $adhan['state']);
        $this->assertSame("{$mosque->id}:2026-12-17:maghrib:ADHAN", $adhan['state_event_key']);

        // Iqamah (17:59..18:04:59 with 6m Maghrib iqamah)
        $iqamah = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 18:01:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::Iqamah->value, $iqamah['state']);
        $this->assertSame('maghrib', $iqamah['active_prayer']);

        // Salah Dim (18:05..18:16:59 with 12m dim)
        $dim = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 18:10:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::SalahDim->value, $dim['state']);

        // Isya defaults to 0-minute iqamah: immediately after 4m Adhan (19:10..19:13:59), enters SalahDim with NO Iqamah screen
        $this->assertSame(0, (int) ($rule->iqamah_minutes['isya'] ?? -1));
        $isyaAdhan = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 19:11:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::Adhan->value, $isyaAdhan['state']);
        $this->assertSame('isya', $isyaAdhan['active_prayer']);

        $isyaAfterAdhan = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 19:14:30', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::SalahDim->value, $isyaAfterAdhan['state']);
        $this->assertSame('isya', $isyaAfterAdhan['active_prayer']);

        // After Isya (20:30 WIB): next prayer crosses midnight boundary to tomorrow's Subuh!
        $afterIsya = $resolver->resolve($mosque, $rule, $today, $tomorrow, null, CarbonImmutable::parse('2026-12-17 20:30:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::Normal->value, $afterIsya['state']);
        $this->assertSame('subuh', $afterIsya['next_prayer']);
        $this->assertSame($tomorrow->subuh_at_utc->utc()->toIso8601String(), $afterIsya['next_prayer_at']);
    }

    public function test_friday_schedule_suppresses_dzuhur_and_activates_jumuah_modes(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        $user = User::factory()->create();
        $rule = PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
        ]));

        // 2026-12-18 is a Friday!
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_schedules_sample.json')), true);
        app(PrayerScheduleService::class)->persistNormalizedKhgtPayload($mosque, $rule, $fixture);

        $fridayDay = PrayerSchedule::query()->forMosque($mosque->id)->whereDate('local_date', '2026-12-18')->currentVerified()->firstOrFail();
        $nextDay = PrayerSchedule::query()->forMosque($mosque->id)->whereDate('local_date', '2026-12-19')->currentVerified()->firstOrFail();

        $friday = FridaySchedule::query()->create([
            'mosque_id' => $mosque->id,
            'friday_date' => '2026-12-18',
            'imam_name' => 'Ust. Ahmad',
            'khatib_name' => 'Ust. Ahmad',
            'muadzin_name' => 'Bpk. Budi',
            'khutbah_theme' => 'Keikhlasan Beribadah',
            'khutbah_starts_at' => CarbonImmutable::parse('2026-12-18 11:45:00', 'Asia/Jakarta')->utc(),
            'prayer_starts_at' => CarbonImmutable::parse('2026-12-18 12:15:00', 'Asia/Jakarta')->utc(),
            'status' => 'published',
            'published_at' => now()->utc(),
            'created_by' => $user->id,
        ]);

        $resolver = app(PrayerModeResolver::class);

        // At 11:37 (Dzuhur time): regular Dzuhur Adhan is SUPPRESSED!
        $atDzuhur = $resolver->resolve($mosque, $rule, $fridayDay, $nextDay, $friday, CarbonImmutable::parse('2026-12-18 11:37:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::Normal->value, $atDzuhur['state']);

        // At 11:50: JUMUAH_KHUTBAH
        $khutbah = $resolver->resolve($mosque, $rule, $fridayDay, $nextDay, $friday, CarbonImmutable::parse('2026-12-18 11:50:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::JumuahKhutbah->value, $khutbah['state']);

        // At 12:20: JUMUAH_DIM
        $dim = $resolver->resolve($mosque, $rule, $fridayDay, $nextDay, $friday, CarbonImmutable::parse('2026-12-18 12:20:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::JumuahDim->value, $dim['state']);
    }

    public function test_calendar_today_fixture_persists_khgt_hijri_date(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'calendar_policy' => 'khgt']);
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_calendar_today_sample.json')), true);

        $service = app(CalendarService::class);
        $day = $service->persistTodayPayload($mosque, $fixture);

        $this->assertNotNull($day);
        $this->assertSame('7 Rajab 1448 H KHGT', $day->hijri_date);
        $this->assertSame(1448, $day->hijri_year);
        $this->assertSame(7, $day->hijri_month);
    }

    public function test_sync_from_khgt_sends_configured_mosque_coordinates_to_schedules_endpoint(): void
    {
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_schedules_sample.json')), true);

        Http::fake([
            'https://api-khgt.muhammadiyah.or.id/api/schedules*' => Http::response($fixture, 200),
        ]);

        $mosque = Mosque::factory()->create([
            'timezone' => 'Asia/Jakarta',
            'latitude' => -7.88871,
            'longitude' => 110.33758,
        ]);

        $rule = PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
        ]));

        $this->assertSame(-7.88871, (float) $rule->latitude);
        $this->assertSame(110.33758, (float) $rule->longitude);

        $result = app(PrayerScheduleService::class)->syncFromKhgt(
            mosque: $mosque->fresh()->load('prayerRule'),
            fromDate: CarbonImmutable::parse('2026-12-17', 'Asia/Jakarta'),
            days: 3,
        );

        $this->assertSame(3, $result['synced']);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_starts_with($request->url(), 'https://api-khgt.muhammadiyah.or.id/api/schedules')
                && (float) $request['lat'] === -7.88871
                && (float) $request['lng'] === 110.33758
                && $request['start_date'] === '2026-12-17'
                && $request['end_date'] === '2026-12-19';
        });
    }

    public function test_calendar_resets_gregorian_at_wib_midnight_and_rolls_hijri_after_maghrib_with_stale_dummy_guard(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'calendar_policy' => 'khgt']);
        PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
            'hijri_rollover_policy' => 'after_maghrib',
        ]));

        // Real KHGT record for today, stale dummy fixture for tomorrow
        CalendarDay::query()->create([
            'mosque_id' => $mosque->id,
            'gregorian_date' => '2026-12-27',
            'hijri_date' => '18 Rajab 1448 H KHGT',
            'hijri_day' => 18,
            'hijri_month' => 7,
            'hijri_month_name' => 'Rajab',
            'hijri_year' => 1448,
            'source' => 'khgt',
            'source_payload' => ['source' => 'official_database'],
            'verified_at' => now()->utc(),
        ]);

        CalendarDay::query()->create([
            'mosque_id' => $mosque->id,
            'gregorian_date' => '2026-12-28',
            'hijri_date' => '13 Jumadil Akhir 1448 H',
            'hijri_day' => 13,
            'hijri_month' => 6,
            'hijri_month_name' => 'Jumadil Akhir',
            'hijri_year' => 1448,
            'source' => 'khgt',
            'source_payload' => ['source' => 'dummy_testing_fixture'],
            'verified_at' => now()->utc(),
        ]);

        $schedule = PrayerSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'local_date' => '2026-12-27',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'imsak_time' => '03:53',
            'subuh_time' => '04:03',
            'syuruq_time' => '05:16',
            'dhuha_time' => '05:43',
            'dzuhur_time' => '11:37',
            'ashar_time' => '15:05',
            'maghrib_time' => '17:56',
            'isya_time' => '19:11',
            'maghrib_at_utc' => CarbonImmutable::parse('2026-12-27 17:56:00', 'Asia/Jakarta')->utc(),
            'verification_status' => 'verified',
            'raw_payload' => [],
            'checksum' => 'test-cal',
            'fetched_at' => now()->utc(),
            'is_current' => true,
        ]);

        $service = app(CalendarService::class);
        $mosque->load('prayerRule');

        // Before Maghrib (17:55 WIB = 10:55 UTC): stays on 18 Rajab 1448 H (KHGT suffix stripped for display)
        $beforeMaghrib = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2026-12-27 10:55:00', 'UTC'),
            $schedule,
        );
        $this->assertSame('2026-12-27', $beforeMaghrib['gregorian_date']);
        $this->assertSame('18 Rajab 1448 H', $beforeMaghrib['hijri_date']);
        $this->assertSame('19 Rajab 1448 H', $beforeMaghrib['hijri_date_after_maghrib']);

        // After Maghrib (18:00 WIB = 11:00 UTC): Gregorian stays 2026-12-27, Hijri rolls to 19 Rajab 1448 H (ignores stale dummy tomorrow)
        $afterMaghrib = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2026-12-27 11:00:00', 'UTC'),
            $schedule,
        );
        $this->assertSame('2026-12-27', $afterMaghrib['gregorian_date']);
        $this->assertSame('19 Rajab 1448 H', $afterMaghrib['hijri_date']);
        $this->assertStringNotContainsString('KHGT', (string) $afterMaghrib['hijri_date']);
        $this->assertSame('after_maghrib', $afterMaghrib['hijri_rollover_policy']);

        // At 00:00 WIB (2026-12-27 17:00:00 UTC): Gregorian resets to 2026-12-28,
        // and stale dummy row (13 Jumadil Akhir) is ignored in favor of advancing from official 18 Rajab -> 19 Rajab 1448 H!
        $midnightWib = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2026-12-27 17:00:00', 'UTC'),
            null,
        );
        $this->assertSame('2026-12-28', $midnightWib['gregorian_date']);
        $this->assertSame('19 Rajab 1448 H', $midnightWib['hijri_date']);
        $this->assertSame('20 Rajab 1448 H', $midnightWib['hijri_date_after_maghrib']);
    }

    public function test_calendar_annual_khgt_sync_persists_all_days_and_rolls_hijri_after_maghrib(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'calendar_policy' => 'khgt']);
        PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
            'hijri_rollover_policy' => 'after_maghrib',
        ]));

        $annualPayload = [
            'success' => true,
            'data' => [
                [
                    'hijri_month' => 'Rajab',
                    'hijri_month_name' => 'Rajab',
                    'hijri_year' => 1448,
                    'calendar_mode' => 'khgt_default',
                    'source' => 'official_database',
                    'days' => [
                        ['gregorian_date' => 27, 'gregorian_month' => 11, 'gregorian_year' => 2026, 'hijri_date' => 18, 'pasaran' => 'Wage'],
                        ['gregorian_date' => 28, 'gregorian_month' => 11, 'gregorian_year' => 2026, 'hijri_date' => 19, 'pasaran' => 'Kliwon'],
                        ['gregorian_date' => 29, 'gregorian_month' => 11, 'gregorian_year' => 2026, 'hijri_date' => 20, 'pasaran' => 'Legi'],
                        ['gregorian_date' => 8, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 30, 'pasaran' => 'Kliwon'],
                    ],
                ],
                [
                    'hijri_month' => 'Syaban',
                    'hijri_month_name' => 'Syaban',
                    'hijri_year' => 1448,
                    'calendar_mode' => 'khgt_default',
                    'source' => 'official_database',
                    'days' => [
                        ['gregorian_date' => 9, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 1, 'pasaran' => 'Legi'],
                    ],
                ],
                [
                    'hijri_month' => 'Muharam',
                    'hijri_month_name' => 'Muharam',
                    'hijri_year' => 1449,
                    'calendar_mode' => 'khgt_default',
                    'source' => 'official_database',
                    'days' => [
                        ['gregorian_date' => 6, 'gregorian_month' => 5, 'gregorian_year' => 2027, 'hijri_date' => 1, 'pasaran' => 'Pon'],
                    ],
                ],
            ],
        ];

        $service = app(CalendarService::class);
        $count = $service->persistAnnualPayload($mosque, $annualPayload);
        $this->assertSame(6, $count);

        $dec28Schedule = PrayerSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'local_date' => '2026-12-28',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'imsak_time' => '03:57',
            'subuh_time' => '04:07',
            'syuruq_time' => '05:21',
            'dhuha_time' => '05:48',
            'dzuhur_time' => '11:42',
            'ashar_time' => '15:09',
            'maghrib_time' => '18:00',
            'isya_time' => '19:16',
            'maghrib_at_utc' => CarbonImmutable::parse('2026-12-28 18:00:00', 'Asia/Jakarta')->utc(),
            'verification_status' => 'verified',
            'raw_payload' => [],
            'checksum' => 'dec28-khgt',
            'fetched_at' => now()->utc(),
            'is_current' => true,
        ]);

        $mosque->load('prayerRule');

        // 2026-12-28 00:05 WIB (before Maghrib): 19 Rajab 1448 H
        $earlyMorning = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2026-12-28 00:05:00', 'Asia/Jakarta')->utc(),
            $dec28Schedule,
        );
        $this->assertSame('2026-12-28', $earlyMorning['gregorian_date']);
        $this->assertSame('19 Rajab 1448 H', $earlyMorning['hijri_date']);
        $this->assertSame('20 Rajab 1448 H', $earlyMorning['hijri_date_after_maghrib']);

        // 2026-12-28 18:01 WIB (after Maghrib): rolls to 20 Rajab 1448 H
        $afterMaghrib = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2026-12-28 18:01:00', 'Asia/Jakarta')->utc(),
            $dec28Schedule,
        );
        $this->assertSame('2026-12-28', $afterMaghrib['gregorian_date']);
        $this->assertSame('20 Rajab 1448 H', $afterMaghrib['hijri_date']);

        // Month boundary (30 Rajab -> 1 Syaban) after Maghrib on 2027-01-08
        $jan8Schedule = PrayerSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'local_date' => '2027-01-08',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'imsak_time' => '04:01',
            'subuh_time' => '04:11',
            'syuruq_time' => '05:26',
            'dhuha_time' => '05:53',
            'dzuhur_time' => '11:47',
            'ashar_time' => '15:13',
            'maghrib_time' => '18:05',
            'isya_time' => '19:21',
            'maghrib_at_utc' => CarbonImmutable::parse('2027-01-08 18:05:00', 'Asia/Jakarta')->utc(),
            'verification_status' => 'verified',
            'raw_payload' => [],
            'checksum' => 'jan8-khgt',
            'fetched_at' => now()->utc(),
            'is_current' => true,
        ]);

        $jan8AfterMaghrib = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2027-01-08 18:06:00', 'Asia/Jakarta')->utc(),
            $jan8Schedule,
        );
        $this->assertSame('30 Rajab 1448 H', $jan8AfterMaghrib['hijri_date_before_maghrib']);
        $this->assertSame('1 Syaban 1448 H', $jan8AfterMaghrib['hijri_date']);

        // Verify KHGT spelling "Muharam" maps to month 1
        $muharam = CalendarDay::query()->forMosque($mosque->id)->whereDate('gregorian_date', '2027-06-06')->firstOrFail();
        $this->assertSame(1, $muharam->hijri_month);
        $this->assertSame('1 Muharam 1449 H', $muharam->hijri_date);
    }

    public function test_friday_without_explicit_khutbah_times_falls_back_to_dzuhur_and_resolves_jumuah_modes(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta']);
        $user = User::factory()->create();
        $rule = PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
        ]));

        // 2026-12-18 is a Friday (Dzuhur 11:36 WIB in fixture)
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/khgt_schedules_sample.json')), true);
        app(PrayerScheduleService::class)->persistNormalizedKhgtPayload($mosque, $rule, $fixture);

        $fridayDay = PrayerSchedule::query()->forMosque($mosque->id)->whereDate('local_date', '2026-12-18')->currentVerified()->firstOrFail();
        $nextDay = PrayerSchedule::query()->forMosque($mosque->id)->whereDate('local_date', '2026-12-19')->currentVerified()->firstOrFail();

        $fridayWithoutTimes = FridaySchedule::query()->create([
            'mosque_id' => $mosque->id,
            'friday_date' => '2026-12-18',
            'imam_name' => 'Ust. Fulan',
            'khatib_name' => 'Ust. Fulan',
            'muadzin_name' => null,
            'khutbah_theme' => null,
            'khutbah_starts_at' => null,
            'prayer_starts_at' => null,
            'status' => 'published',
            'published_at' => now()->utc(),
            'created_by' => $user->id,
        ]);

        $resolver = app(PrayerModeResolver::class);

        // Friday morning (09:00 WIB): next prayer points to Jumuah (at Dzuhur fallback 11:36), NOT skipped to Ashar!
        $morning = $resolver->resolve($mosque, $rule, $fridayDay, $nextDay, $fridayWithoutTimes, CarbonImmutable::parse('2026-12-18 09:00:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::Normal->value, $morning['state']);
        $this->assertSame('jumuah', $morning['next_prayer']);
        $this->assertSame($fridayDay->dzuhur_at_utc->utc()->toIso8601String(), $morning['next_prayer_at']);

        // At 11:40 WIB (during fallback 25m khutbah window 11:36..12:01): JUMUAH_KHUTBAH
        $khutbah = $resolver->resolve($mosque, $rule, $fridayDay, $nextDay, $fridayWithoutTimes, CarbonImmutable::parse('2026-12-18 11:40:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::JumuahKhutbah->value, $khutbah['state']);

        // At 12:05 WIB (after 25m khutbah -> JUMUAH_DIM): JUMUAH_DIM
        $dim = $resolver->resolve($mosque, $rule, $fridayDay, $nextDay, $fridayWithoutTimes, CarbonImmutable::parse('2026-12-18 12:05:00', 'Asia/Jakarta')->utc());
        $this->assertSame(PrayerDisplayState::JumuahDim->value, $dim['state']);
    }

    public function test_sync_today_from_khgt_fetches_previous_year_in_early_january_when_current_year_starts_later(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Jakarta'));
        config()->set('masjid.khgt.max_retries', 1);

        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'calendar_policy' => 'khgt']);
        PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
            'hijri_rollover_policy' => 'after_maghrib',
        ]));

        $todayCalls = 0;
        Http::fake(function (HttpClientRequest $request) use (&$todayCalls) {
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
                                ['gregorian_date' => 1, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 23, 'pasaran' => 'Pon'],
                                ['gregorian_date' => 2, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 24, 'pasaran' => 'Wage'],
                                ['gregorian_date' => 3, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 25, 'pasaran' => 'Kliwon'],
                                ['gregorian_date' => 8, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 30, 'pasaran' => 'Kliwon'],
                            ],
                        ],
                    ],
                ], 200);
            }

            if (str_ends_with($request->url(), '/api/calendar/2027')) {
                return Http::response([
                    'success' => true,
                    'data' => [
                        [
                            'hijri_month' => 'Syaban',
                            'hijri_month_name' => 'Syaban',
                            'hijri_year' => 1448,
                            'calendar_mode' => 'khgt_default',
                            'source' => 'official_database',
                            'days' => [
                                ['gregorian_date' => 9, 'gregorian_month' => 0, 'gregorian_year' => 2027, 'hijri_date' => 1, 'pasaran' => 'Legi'],
                            ],
                        ],
                    ],
                ], 200);
            }

            if (str_contains($request->url(), '/api/calendar/today')) {
                $todayCalls++;

                return Http::response(['success' => false, 'message' => 'Data untuk tanggal tersebut tidak tersedia'], 404);
            }

            return Http::response(['success' => false], 404);
        });

        $service = app(CalendarService::class);
        $mosque->load('prayerRule');

        $syncedToday = $service->syncTodayFromKhgt($mosque);
        $this->assertNotNull($syncedToday);
        $this->assertSame('24 Rajab 1448 H', $syncedToday->hijri_date);
        $this->assertSame(0, $todayCalls);

        $schedule = PrayerSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'local_date' => '2027-01-02',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'imsak_time' => '03:58',
            'subuh_time' => '04:08',
            'syuruq_time' => '05:23',
            'dhuha_time' => '05:50',
            'dzuhur_time' => '11:44',
            'ashar_time' => '15:11',
            'maghrib_time' => '18:02',
            'isya_time' => '19:18',
            'maghrib_at_utc' => CarbonImmutable::parse('2027-01-02 18:02:00', 'Asia/Jakarta')->utc(),
            'verification_status' => 'verified',
            'raw_payload' => [],
            'checksum' => 'jan2-2027',
            'fetched_at' => now()->utc(),
            'is_current' => true,
        ]);

        $before = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2027-01-02 17:59:59', 'Asia/Jakarta')->utc(), $schedule);
        $this->assertSame('24 Rajab 1448 H', $before['hijri_date']);
        $this->assertSame('25 Rajab 1448 H', $before['hijri_date_after_maghrib']);

        $after = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2027-01-02 18:02:00', 'Asia/Jakarta')->utc(), $schedule);
        $this->assertSame('25 Rajab 1448 H', $after['hijri_date']);
    }

    public function test_sync_today_from_khgt_covers_late_december_and_next_year_transition(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-12-28 10:00:00', 'Asia/Jakarta'));
        config()->set('masjid.khgt.max_retries', 1);

        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'calendar_policy' => 'khgt']);
        PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
            'hijri_rollover_policy' => 'after_maghrib',
        ]));

        Http::fake([
            '*/api/calendar/2027' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'hijri_month' => 'Rajab',
                        'hijri_month_name' => 'Rajab',
                        'hijri_year' => 1449,
                        'calendar_mode' => 'khgt_default',
                        'source' => 'official_database',
                        'days' => [
                            ['gregorian_date' => 28, 'gregorian_month' => 11, 'gregorian_year' => 2027, 'hijri_date' => 30, 'pasaran' => 'Wage'],
                        ],
                    ],
                ],
            ], 200),
            '*/api/calendar/2028' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'hijri_month' => 'Syaban',
                        'hijri_month_name' => 'Syaban',
                        'hijri_year' => 1449,
                        'calendar_mode' => 'khgt_default',
                        'source' => 'official_database',
                        'days' => [
                            ['gregorian_date' => 29, 'gregorian_month' => 11, 'gregorian_year' => 2027, 'hijri_date' => 1, 'pasaran' => 'Kliwon'],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = app(CalendarService::class);
        $mosque->load('prayerRule');

        $synced = $service->syncTodayFromKhgt($mosque);
        $this->assertNotNull($synced);
        $this->assertSame('30 Rajab 1449 H', $synced->hijri_date);

        $dec28Schedule = PrayerSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'local_date' => '2027-12-28',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'imsak_time' => '03:56',
            'subuh_time' => '04:06',
            'syuruq_time' => '05:21',
            'dhuha_time' => '05:48',
            'dzuhur_time' => '11:42',
            'ashar_time' => '15:09',
            'maghrib_time' => '18:00',
            'isya_time' => '19:16',
            'maghrib_at_utc' => CarbonImmutable::parse('2027-12-28 18:00:00', 'Asia/Jakarta')->utc(),
            'verification_status' => 'verified',
            'raw_payload' => [],
            'checksum' => 'dec28-2027',
            'fetched_at' => now()->utc(),
            'is_current' => true,
        ]);

        $before = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2027-12-28 17:59:00', 'Asia/Jakarta')->utc(), $dec28Schedule);
        $this->assertSame('30 Rajab 1449 H', $before['hijri_date']);
        $this->assertSame('1 Syaban 1449 H', $before['hijri_date_after_maghrib']);

        $after = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2027-12-28 18:01:00', 'Asia/Jakarta')->utc(), $dec28Schedule);
        $this->assertSame('1 Syaban 1449 H', $after['hijri_date']);
    }

    public function test_calendar_rolls_hijri_year_after_maghrib_and_handles_leap_year_advancement(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'calendar_policy' => 'khgt']);
        PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
            'hijri_rollover_policy' => 'after_maghrib',
        ]));

        $service = app(CalendarService::class);
        $service->persistAnnualPayload($mosque, [
            'success' => true,
            'data' => [
                [
                    'hijri_month' => 'Zulhijah',
                    'hijri_month_name' => 'Zulhijah',
                    'hijri_year' => 1448,
                    'days' => [
                        ['gregorian_date' => 5, 'gregorian_month' => 5, 'gregorian_year' => 2027, 'hijri_date' => 30, 'pasaran' => 'Wage'],
                    ],
                ],
                [
                    'hijri_month' => 'Muharam',
                    'hijri_month_name' => 'Muharam',
                    'hijri_year' => 1449,
                    'days' => [
                        ['gregorian_date' => 6, 'gregorian_month' => 5, 'gregorian_year' => 2027, 'hijri_date' => 1, 'pasaran' => 'Kliwon'],
                        ['gregorian_date' => 7, 'gregorian_month' => 5, 'gregorian_year' => 2027, 'hijri_date' => 2, 'pasaran' => 'Legi'],
                    ],
                ],
            ],
        ]);

        $jun5Schedule = PrayerSchedule::query()->create([
            'mosque_id' => $mosque->id,
            'local_date' => '2027-06-05',
            'timezone' => 'Asia/Jakarta',
            'source' => 'khgt',
            'imsak_time' => '04:15',
            'subuh_time' => '04:25',
            'syuruq_time' => '05:45',
            'dhuha_time' => '06:10',
            'dzuhur_time' => '11:40',
            'ashar_time' => '15:00',
            'maghrib_time' => '17:35',
            'isya_time' => '18:50',
            'maghrib_at_utc' => CarbonImmutable::parse('2027-06-05 17:35:00', 'Asia/Jakarta')->utc(),
            'verification_status' => 'verified',
            'raw_payload' => [],
            'checksum' => 'jun5-2027',
            'fetched_at' => now()->utc(),
            'is_current' => true,
        ]);

        $mosque->load('prayerRule');

        $beforeMaghrib = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2027-06-05 17:34:00', 'Asia/Jakarta')->utc(), $jun5Schedule);
        $this->assertSame('30 Zulhijah 1448 H', $beforeMaghrib['hijri_date']);

        $afterMaghrib = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2027-06-05 17:35:00', 'Asia/Jakarta')->utc(), $jun5Schedule);
        $this->assertSame('1 Muharam 1449 H', $afterMaghrib['hijri_date']);

        $nextMorning = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2027-06-06 00:05:00', 'Asia/Jakarta')->utc(), null);
        $this->assertSame('1 Muharam 1449 H', $nextMorning['hijri_date']);
        $this->assertSame('2 Muharam 1449 H', $nextMorning['hijri_date_after_maghrib']);

        // Leap year tabular advancement test: 1450 H is a leap year ((11*1450+14)%30 = 4 < 11 -> Zulhijah has 30 days)
        CalendarDay::query()->create([
            'mosque_id' => $mosque->id,
            'gregorian_date' => '2029-05-12',
            'hijri_date' => '29 Zulhijah 1450 H',
            'hijri_day' => 29,
            'hijri_month' => 12,
            'hijri_month_name' => 'Zulhijah',
            'hijri_year' => 1450,
            'source' => 'khgt',
            'source_payload' => ['source' => 'official_database'],
            'verified_at' => now()->utc(),
        ]);

        $leapDay30 = $service->resolveForDisplay($mosque, CarbonImmutable::parse('2029-05-13 10:00:00', 'Asia/Jakarta')->utc(), null);
        $this->assertSame('30 Zulhijah 1450 H', $leapDay30['hijri_date']);
        $this->assertSame('1 Muharam 1451 H', $leapDay30['hijri_date_after_maghrib']);
    }

    public function test_calendar_falls_back_cleanly_when_calendar_days_table_is_empty_and_still_rolls_after_maghrib(): void
    {
        $mosque = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'calendar_policy' => 'khgt']);
        PrayerRule::query()->create(array_merge(PrayerRule::defaultAttributes(), [
            'mosque_id' => $mosque->id,
            'timezone' => 'Asia/Jakarta',
            'hijri_rollover_policy' => 'after_maghrib',
        ]));

        $service = app(CalendarService::class);
        $mosque->load('prayerRule');

        $beforeFallbackMaghrib = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2027-01-02 15:00:00', 'Asia/Jakarta')->utc(),
            null,
        );

        $this->assertNotNull($beforeFallbackMaghrib['hijri_date']);
        $this->assertStringEndsWith(' H', $beforeFallbackMaghrib['hijri_date']);
        $this->assertStringStartsWith('fallback_', $beforeFallbackMaghrib['calendar_source']);
        $this->assertNull($beforeFallbackMaghrib['verified_at']);
        $this->assertNotNull($beforeFallbackMaghrib['maghrib_at_utc']);
        $this->assertNotSame($beforeFallbackMaghrib['hijri_date_before_maghrib'], $beforeFallbackMaghrib['hijri_date_after_maghrib']);

        $afterFallbackMaghrib = $service->resolveForDisplay(
            $mosque,
            CarbonImmutable::parse('2027-01-02 18:05:00', 'Asia/Jakarta')->utc(),
            null,
        );

        $this->assertSame($beforeFallbackMaghrib['hijri_date_after_maghrib'], $afterFallbackMaghrib['hijri_date']);
    }
}

<?php

namespace Tests\Unit\Services;

use App\Enums\PrayerDisplayState;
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
}

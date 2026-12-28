<?php

namespace Tests\Unit\Services;

use App\Models\Mosque;
use App\Services\Weather\WeatherService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'masjid.weather.enabled' => true,
            'masjid.weather.cache_ttl_seconds' => 300,
            'masjid.weather.stale_ttl_seconds' => 21600,
            'masjid.weather.failure_cooldown_seconds' => 60,
        ]);
    }

    public function test_auto_provider_prefers_bmkg_when_adm4_is_configured_and_caches_for_five_minutes(): void
    {
        $mosque = Mosque::factory()->create([
            'latitude' => -7.8887136,
            'longitude' => 110.3375875,
        ]);

        Http::fake([
            'api.bmkg.go.id/*' => Http::response([
                'data' => [
                    [
                        'cuaca' => [
                            [
                                [
                                    'utc_datetime' => '2026-12-29 03:00:00',
                                    't' => 29,
                                    'hu' => 68,
                                    'weather_desc' => 'Cerah Berawan',
                                    'weather_desc_en' => 'Partly Cloudy',
                                ],
                                [
                                    'utc_datetime' => '2026-12-29 06:00:00',
                                    't' => 32,
                                    'hu' => 58,
                                    'weather_desc' => 'Cerah',
                                    'weather_desc_en' => 'Sunny',
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = app(WeatherService::class);
        $now = CarbonImmutable::parse('2026-12-29 03:15:00', 'UTC');
        $settings = [
            'weather_enabled' => true,
            'weather_provider' => 'auto',
            'weather_bmkg_adm4' => '34.02.08.2003',
        ];

        $first = $service->resolveForMosque($mosque, $settings, $now);

        $this->assertTrue($first['available']);
        $this->assertSame('bmkg', $first['source']);
        $this->assertSame(29, $first['temperature_c']);
        $this->assertSame(68, $first['humidity']);
        $this->assertSame('Cerah Berawan', $first['condition_id']);
        $this->assertFalse($first['is_stale']);

        // Second call within 5 minutes hits fresh cache with zero additional HTTP calls
        $second = $service->resolveForMosque($mosque, $settings, $now->addMinutes(2));
        $this->assertSame(29, $second['temperature_c']);
        Http::assertSentCount(1);
    }

    public function test_auto_provider_falls_back_to_open_meteo_when_bmkg_fails(): void
    {
        $mosque = Mosque::factory()->create([
            'latitude' => -7.8887136,
            'longitude' => 110.3375875,
        ]);

        Http::fake([
            'api.bmkg.go.id/*' => Http::response([], 503),
            'api.open-meteo.com/*' => Http::response([
                'current' => [
                    'temperature_2m' => 28.6,
                    'relative_humidity_2m' => 72,
                    'weather_code' => 2,
                ],
            ], 200),
        ]);

        $service = app(WeatherService::class);
        $result = $service->resolveForMosque($mosque, [
            'weather_enabled' => true,
            'weather_provider' => 'auto',
            'weather_bmkg_adm4' => '34.02.08.2003',
        ], CarbonImmutable::parse('2026-12-29 04:00:00', 'UTC'));

        $this->assertTrue($result['available']);
        $this->assertSame('open_meteo', $result['source']);
        $this->assertSame(29, $result['temperature_c']);
        $this->assertSame(72, $result['humidity']);
        $this->assertSame('Cerah berawan', $result['condition_id']);
        $this->assertSame('Partly cloudy', $result['condition_en']);
    }

    public function test_returns_stale_cache_when_offline_after_fresh_cache_expires(): void
    {
        $mosque = Mosque::factory()->create([
            'latitude' => -7.8887136,
            'longitude' => 110.3375875,
        ]);

        $service = app(WeatherService::class);
        $settings = [
            'weather_enabled' => true,
            'weather_provider' => 'open_meteo',
            'weather_bmkg_adm4' => null,
        ];

        Http::fakeSequence('api.open-meteo.com/*')
            ->push([
                'current' => [
                    'temperature_2m' => 27.4,
                    'relative_humidity_2m' => 76,
                    'weather_code' => 61,
                ],
            ], 200)
            ->pushStatus(500);

        $live = $service->resolveForMosque($mosque, $settings, CarbonImmutable::parse('2026-12-29 05:00:00', 'UTC'));
        $this->assertTrue($live['available']);
        $this->assertSame(27, $live['temperature_c']);
        $this->assertSame('Hujan ringan', $live['condition_id']);
        $this->assertFalse($live['is_stale']);

        // Force refresh when API is down -> returns stale cached value gracefully
        $stale = $service->resolveForMosque($mosque, $settings, CarbonImmutable::parse('2026-12-29 05:10:00', 'UTC'), forceRefresh: true);
        $this->assertTrue($stale['available']);
        $this->assertSame(27, $stale['temperature_c']);
        $this->assertTrue($stale['is_stale']);
    }
}

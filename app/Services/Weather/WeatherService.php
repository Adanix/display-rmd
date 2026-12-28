<?php

namespace App\Services\Weather;

use App\Models\DisplaySetting;
use App\Models\Mosque;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WeatherService
{
    /**
     * WMO weather code labels in Indonesian and English.
     *
     * @var array<int, array{id: string, en: string}>
     */
    private const WMO_DESCRIPTIONS = [
        0 => ['id' => 'Cerah', 'en' => 'Clear sky'],
        1 => ['id' => 'Cerah berawan', 'en' => 'Mainly clear'],
        2 => ['id' => 'Cerah berawan', 'en' => 'Partly cloudy'],
        3 => ['id' => 'Berawan', 'en' => 'Overcast'],
        45 => ['id' => 'Berkabut', 'en' => 'Foggy'],
        48 => ['id' => 'Kabut tebal', 'en' => 'Depositing rime fog'],
        51 => ['id' => 'Gerimis ringan', 'en' => 'Light drizzle'],
        53 => ['id' => 'Gerimis', 'en' => 'Moderate drizzle'],
        55 => ['id' => 'Gerimis lebat', 'en' => 'Dense drizzle'],
        56 => ['id' => 'Gerimis dingin', 'en' => 'Freezing drizzle'],
        57 => ['id' => 'Gerimis lebat', 'en' => 'Dense freezing drizzle'],
        61 => ['id' => 'Hujan ringan', 'en' => 'Light rain'],
        63 => ['id' => 'Hujan sedang', 'en' => 'Moderate rain'],
        65 => ['id' => 'Hujan lebat', 'en' => 'Heavy rain'],
        66 => ['id' => 'Hujan dingin', 'en' => 'Freezing rain'],
        67 => ['id' => 'Hujan lebat', 'en' => 'Heavy freezing rain'],
        71 => ['id' => 'Hujan salju ringan', 'en' => 'Light snow'],
        73 => ['id' => 'Hujan salju', 'en' => 'Moderate snow'],
        75 => ['id' => 'Hujan salju lebat', 'en' => 'Heavy snow'],
        80 => ['id' => 'Hujan lokal ringan', 'en' => 'Light rain showers'],
        81 => ['id' => 'Hujan lokal', 'en' => 'Rain showers'],
        82 => ['id' => 'Hujan deras', 'en' => 'Heavy rain showers'],
        95 => ['id' => 'Hujan petir', 'en' => 'Thunderstorm'],
        96 => ['id' => 'Hujan petir', 'en' => 'Thunderstorm with hail'],
        99 => ['id' => 'Hujan petir lebat', 'en' => 'Severe thunderstorm'],
    ];

    /**
     * Resolve weather payload for the TV display using 5-minute fresh cache
     * and 6-hour stale fallback so offline operation never degrades the TV UI.
     *
     * @param  array<string, mixed>  $displaySettings
     * @return array{
     *     available: bool,
     *     temperature_c: int|null,
     *     humidity: int|null,
     *     condition_id: string|null,
     *     condition_en: string|null,
     *     source: string|null,
     *     fetched_at: string|null,
     *     is_stale: bool
     * }
     */
    public function resolveForMosque(
        Mosque $mosque,
        array $displaySettings = [],
        ?CarbonInterface $nowUtc = null,
        bool $forceRefresh = false,
    ): array {
        $normalized = DisplaySetting::normalizeSettings($displaySettings);
        $globallyEnabled = (bool) config('masjid.weather.enabled', true);

        if (! $globallyEnabled || ! (bool) ($normalized['weather_enabled'] ?? true)) {
            return $this->unavailablePayload();
        }

        $provider = (string) ($normalized['weather_provider'] ?? config('masjid.weather.provider', 'auto'));
        $adm4 = trim((string) ($normalized['weather_bmkg_adm4'] ?? ''));
        $freshKey = $this->freshCacheKey($mosque->id, $provider, $adm4);
        $staleKey = $this->staleCacheKey($mosque->id, $provider, $adm4);
        $cooldownKey = $this->cooldownCacheKey($mosque->id, $provider, $adm4);

        if (! $forceRefresh) {
            /** @var array<string, mixed>|null $cached */
            $cached = Cache::get($freshKey);
            if (is_array($cached) && ($cached['available'] ?? false) === true) {
                return $this->normalizeWeatherPayload($cached, false);
            }

            if (Cache::has($cooldownKey)) {
                return $this->staleFallback($staleKey);
            }
        }

        $now = $nowUtc !== null ? CarbonImmutable::instance($nowUtc)->utc() : CarbonImmutable::now('UTC');
        $fetched = $this->fetchLive($mosque, $provider, $adm4, $now);

        if ($fetched !== null) {
            $freshTtl = max(60, (int) config('masjid.weather.cache_ttl_seconds', 300));
            $staleTtl = max($freshTtl, (int) config('masjid.weather.stale_ttl_seconds', 21600));

            Cache::put($freshKey, $fetched, $freshTtl);
            Cache::put($staleKey, $fetched, $staleTtl);
            Cache::forget($cooldownKey);

            return $this->normalizeWeatherPayload($fetched, false);
        }

        $cooldownTtl = max(15, (int) config('masjid.weather.failure_cooldown_seconds', 60));
        Cache::put($cooldownKey, true, $cooldownTtl);

        return $this->staleFallback($staleKey);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchLive(Mosque $mosque, string $provider, string $adm4, CarbonImmutable $nowUtc): ?array
    {
        if ($provider === 'bmkg') {
            return $adm4 !== '' ? $this->fetchFromBmkg($adm4, $nowUtc) : null;
        }

        if ($provider === 'open_meteo') {
            return $this->fetchFromOpenMeteo($mosque, $nowUtc);
        }

        // Auto mode: prefer BMKG when adm4 code is configured, fallback cleanly to Open-Meteo
        if ($adm4 !== '') {
            $bmkg = $this->fetchFromBmkg($adm4, $nowUtc);
            if ($bmkg !== null) {
                return $bmkg;
            }
        }

        return $this->fetchFromOpenMeteo($mosque, $nowUtc);
    }

    /**
     * Fetch current/nearest forecast slot from BMKG public API.
     *
     * @return array<string, mixed>|null
     */
    private function fetchFromBmkg(string $adm4, CarbonImmutable $nowUtc): ?array
    {
        $baseUrl = rtrim((string) config('masjid.weather.bmkg_base_url', 'https://api.bmkg.go.id/publik/prakiraan-cuaca'), '/');
        $connectTimeout = max(1, (int) config('masjid.weather.connect_timeout', 2));
        $timeout = max(2, (int) config('masjid.weather.timeout', 3));

        try {
            $response = Http::acceptJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($baseUrl, ['adm4' => $adm4]);

            if (! $response->successful()) {
                return null;
            }

            /** @var array<string, mixed>|null $json */
            $json = $response->json();
            if (! is_array($json)) {
                return null;
            }

            $slot = $this->pickNearestBmkgSlot($json, $nowUtc);
            if ($slot === null) {
                return null;
            }

            $tempRaw = $slot['t'] ?? null;
            $humidityRaw = $slot['hu'] ?? null;
            if (! is_numeric($tempRaw)) {
                return null;
            }

            $condId = trim((string) ($slot['weather_desc'] ?? ''));
            $condEn = trim((string) ($slot['weather_desc_en'] ?? ''));

            return [
                'available' => true,
                'temperature_c' => (int) round((float) $tempRaw),
                'humidity' => is_numeric($humidityRaw) ? max(0, min(100, (int) round((float) $humidityRaw))) : null,
                'condition_id' => $condId !== '' ? $condId : 'Cerah berawan',
                'condition_en' => $condEn !== '' ? $condEn : ($condId !== '' ? $condId : 'Partly cloudy'),
                'source' => 'bmkg',
                'fetched_at' => $nowUtc->toIso8601String(),
                'is_stale' => false,
            ];
        } catch (Throwable $e) {
            Log::info('BMKG weather fetch failed; will fallback if available.', [
                'adm4' => $adm4,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>|null
     */
    private function pickNearestBmkgSlot(array $json, CarbonImmutable $nowUtc): ?array
    {
        $entries = [];
        $dataList = is_array($json['data'] ?? null) ? $json['data'] : [];

        foreach ($dataList as $block) {
            if (! is_array($block) || ! is_array($block['cuaca'] ?? null)) {
                continue;
            }
            foreach ($block['cuaca'] as $group) {
                if (is_array($group) && isset($group['t'])) {
                    $entries[] = $group;
                } elseif (is_array($group)) {
                    foreach ($group as $item) {
                        if (is_array($item) && isset($item['t'])) {
                            $entries[] = $item;
                        }
                    }
                }
            }
        }

        if ($entries === []) {
            return null;
        }

        $nowTs = $nowUtc->getTimestamp();
        $bestSlot = null;
        $bestDistance = PHP_INT_MAX;

        foreach ($entries as $item) {
            $rawTime = (string) ($item['utc_datetime'] ?? $item['datetime'] ?? '');
            if ($rawTime === '') {
                continue;
            }
            try {
                $slotTime = CarbonImmutable::parse($rawTime, 'UTC');
            } catch (Throwable) {
                continue;
            }

            $distance = abs($slotTime->getTimestamp() - $nowTs);
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $bestSlot = $item;
            }
        }

        return $bestSlot ?? $entries[0];
    }

    /**
     * Fetch live weather from Open-Meteo using the mosque's exact coordinates.
     *
     * @return array<string, mixed>|null
     */
    private function fetchFromOpenMeteo(Mosque $mosque, CarbonImmutable $nowUtc): ?array
    {
        $lat = $mosque->prayerRule?->latitude ?? $mosque->latitude ?? config('masjid.khgt.default_latitude');
        $lon = $mosque->prayerRule?->longitude ?? $mosque->longitude ?? config('masjid.khgt.default_longitude');

        if (! is_numeric($lat) || ! is_numeric($lon)) {
            return null;
        }

        $baseUrl = rtrim((string) config('masjid.weather.open_meteo_base_url', 'https://api.open-meteo.com/v1/forecast'), '/');
        $connectTimeout = max(1, (int) config('masjid.weather.connect_timeout', 2));
        $timeout = max(2, (int) config('masjid.weather.timeout', 3));

        try {
            $response = Http::acceptJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($baseUrl, [
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lon,
                    'current' => 'temperature_2m,relative_humidity_2m,weather_code',
                    'timezone' => 'auto',
                ]);

            if (! $response->successful()) {
                return null;
            }

            /** @var array<string, mixed>|null $json */
            $json = $response->json();
            $current = is_array($json['current'] ?? null) ? $json['current'] : null;

            if ($current === null || ! is_numeric($current['temperature_2m'] ?? null)) {
                return null;
            }

            $wmoCode = is_numeric($current['weather_code'] ?? null) ? (int) $current['weather_code'] : 2;
            $desc = self::WMO_DESCRIPTIONS[$wmoCode] ?? ['id' => 'Cerah berawan', 'en' => 'Partly cloudy'];
            $humidityRaw = $current['relative_humidity_2m'] ?? null;

            return [
                'available' => true,
                'temperature_c' => (int) round((float) $current['temperature_2m']),
                'humidity' => is_numeric($humidityRaw) ? max(0, min(100, (int) round((float) $humidityRaw))) : null,
                'condition_id' => $desc['id'],
                'condition_en' => $desc['en'],
                'source' => 'open_meteo',
                'fetched_at' => $nowUtc->toIso8601String(),
                'is_stale' => false,
            ];
        } catch (Throwable $e) {
            Log::info('Open-Meteo weather fetch failed.', [
                'mosque_id' => $mosque->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array{
     *     available: bool,
     *     temperature_c: int|null,
     *     humidity: int|null,
     *     condition_id: string|null,
     *     condition_en: string|null,
     *     source: string|null,
     *     fetched_at: string|null,
     *     is_stale: bool
     * }
     */
    private function staleFallback(string $staleKey): array
    {
        /** @var array<string, mixed>|null $stale */
        $stale = Cache::get($staleKey);
        if (is_array($stale) && ($stale['available'] ?? false) === true) {
            return $this->normalizeWeatherPayload($stale, true);
        }

        return $this->unavailablePayload();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     available: bool,
     *     temperature_c: int|null,
     *     humidity: int|null,
     *     condition_id: string|null,
     *     condition_en: string|null,
     *     source: string|null,
     *     fetched_at: string|null,
     *     is_stale: bool
     * }
     */
    private function normalizeWeatherPayload(array $data, bool $isStale): array
    {
        return [
            'available' => true,
            'temperature_c' => isset($data['temperature_c']) ? (int) $data['temperature_c'] : null,
            'humidity' => isset($data['humidity']) ? (int) $data['humidity'] : null,
            'condition_id' => isset($data['condition_id']) ? (string) $data['condition_id'] : null,
            'condition_en' => isset($data['condition_en']) ? (string) $data['condition_en'] : null,
            'source' => isset($data['source']) ? (string) $data['source'] : null,
            'fetched_at' => isset($data['fetched_at']) ? (string) $data['fetched_at'] : null,
            'is_stale' => $isStale,
        ];
    }

    /**
     * @return array{
     *     available: bool,
     *     temperature_c: int|null,
     *     humidity: int|null,
     *     condition_id: string|null,
     *     condition_en: string|null,
     *     source: string|null,
     *     fetched_at: string|null,
     *     is_stale: bool
     * }
     */
    private function unavailablePayload(): array
    {
        return [
            'available' => false,
            'temperature_c' => null,
            'humidity' => null,
            'condition_id' => null,
            'condition_en' => null,
            'source' => null,
            'fetched_at' => null,
            'is_stale' => false,
        ];
    }

    private function freshCacheKey(string $mosqueId, string $provider, string $adm4): string
    {
        return 'mdis_weather:fresh:'.$mosqueId.':'.md5($provider.'|'.$adm4);
    }

    private function staleCacheKey(string $mosqueId, string $provider, string $adm4): string
    {
        return 'mdis_weather:stale:'.$mosqueId.':'.md5($provider.'|'.$adm4);
    }

    private function cooldownCacheKey(string $mosqueId, string $provider, string $adm4): string
    {
        return 'mdis_weather:cooldown:'.$mosqueId.':'.md5($provider.'|'.$adm4);
    }
}

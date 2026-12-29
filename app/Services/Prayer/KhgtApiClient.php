<?php

namespace App\Services\Prayer;

use App\Models\IntegrationSyncLog;
use App\Models\Mosque;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class KhgtApiClient
{
    /**
     * @return array<string, mixed>
     */
    public function fetchSchedules(Mosque $mosque, float $lat, float $lng, string $startDate, string $endDate): array
    {
        return $this->executeLogged(
            mosque: $mosque,
            operation: 'schedules.range',
            metadata: ['lat' => $lat, 'lng' => $lng, 'start_date' => $startDate, 'end_date' => $endDate],
            callback: fn (): Response => $this->request()->get('/api/schedules', [
                'lat' => $lat,
                'lng' => $lng,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchTodayCalendar(Mosque $mosque): array
    {
        return $this->executeLogged(
            mosque: $mosque,
            operation: 'calendar.today',
            metadata: [],
            callback: fn (): Response => $this->request()->get('/api/calendar/today'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchAnnualCalendar(Mosque $mosque, int $year): array
    {
        return $this->executeLogged(
            mosque: $mosque,
            operation: 'calendar.annual',
            metadata: ['year' => $year],
            callback: fn (): Response => $this->request()->get("/api/calendar/{$year}"),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function searchLocation(Mosque $mosque, string $query): array
    {
        return $this->executeLogged(
            mosque: $mosque,
            operation: 'sholat.search',
            metadata: ['q' => $query],
            callback: fn (): Response => $this->request()->post('/api/sholat/search', [
                'q' => $query,
            ]),
        );
    }

    private function request(): PendingRequest
    {
        $baseUrl = rtrim((string) config('masjid.khgt.base_url'), '/');
        $connectTimeout = (int) config('masjid.khgt.connect_timeout', 5);
        $timeout = (int) config('masjid.khgt.timeout', 15);
        $maxRetries = (int) config('masjid.khgt.max_retries', 3);

        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->withOptions(['allow_redirects' => false])
            ->connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->retry(
                times: $maxRetries,
                sleepMilliseconds: function (int $attempt, Throwable $exception): int {
                    if ($exception instanceof RequestException && $exception->response !== null) {
                        $retryAfter = $exception->response->header('Retry-After');
                        if (is_numeric($retryAfter)) {
                            return min(10, max(0, (int) $retryAfter)) * 1000;
                        }
                    }

                    return (int) (min(4000, (2 ** $attempt) * 250) + random_int(0, 150));
                },
                when: function (Throwable $exception): bool {
                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    if ($exception instanceof RequestException && $exception->response !== null) {
                        $status = $exception->response->status();

                        return $status === 429 || $status >= 500;
                    }

                    return false;
                },
                throw: false,
            );
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  callable(): Response  $callback
     * @return array<string, mixed>
     */
    private function executeLogged(Mosque $mosque, string $operation, array $metadata, callable $callback): array
    {
        $startedAt = now()->utc();
        $startMicro = microtime(true);

        $log = IntegrationSyncLog::query()->create([
            'mosque_id' => $mosque->id,
            'provider' => 'khgt',
            'operation' => $operation,
            'status' => 'running',
            'started_at' => $startedAt,
            'redacted_metadata' => $metadata,
        ]);

        try {
            $response = $callback();
            $durationMs = (int) round((microtime(true) - $startMicro) * 1000);
            $json = $response->json();

            if (! $response->successful() || ! is_array($json) || ($json['success'] ?? false) !== true) {
                $errorCode = ! $response->successful()
                    ? 'http_'.$response->status()
                    : 'invalid_provider_payload';

                $log->update([
                    'status' => 'failed',
                    'http_status' => $response->status(),
                    'completed_at' => now()->utc(),
                    'duration_ms' => $durationMs,
                    'error_code' => $errorCode,
                ]);

                throw new RuntimeException("KHGT API request failed ({$errorCode}).");
            }

            $log->update([
                'status' => 'success',
                'http_status' => $response->status(),
                'completed_at' => now()->utc(),
                'duration_ms' => $durationMs,
            ]);

            return $json;
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startMicro) * 1000);

            if ($log->status === 'running') {
                $log->update([
                    'status' => 'failed',
                    'completed_at' => now()->utc(),
                    'duration_ms' => $durationMs,
                    'error_code' => $e instanceof ConnectionException ? 'network_timeout' : 'provider_error',
                ]);
            }

            throw $e;
        }
    }
}

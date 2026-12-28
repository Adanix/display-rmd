<?php

namespace App\Jobs;

use App\Models\Mosque;
use App\Services\Weather\WeatherService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncMosqueWeather implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ?string $mosqueId = null) {}

    public function handle(WeatherService $weatherService): void
    {
        $query = Mosque::query()->where('is_active', true)->with(['displaySetting', 'prayerRule']);

        if ($this->mosqueId !== null) {
            $query->where('id', $this->mosqueId);
        }

        foreach ($query->get() as $mosque) {
            try {
                $weatherService->resolveForMosque(
                    mosque: $mosque,
                    displaySettings: $mosque->displaySetting?->settings ?? [],
                    forceRefresh: true,
                );
            } catch (Throwable $e) {
                Log::warning('Scheduled mosque weather sync failed.', [
                    'mosque_id' => $mosque->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}

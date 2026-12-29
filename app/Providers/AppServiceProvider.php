<?php

namespace App\Providers;

use App\Models\Mosque;
use App\Models\User;
use App\Support\Clock;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, fn (): Clock => new Clock);
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        RateLimiter::for('tv-pairing', function (Request $request): Limit {
            return Limit::perMinute(5)->by('tv-pair|'.$request->ip());
        });

        RateLimiter::for('tv-api', function (Request $request): Limit {
            $device = $request->attributes->get('tvDevice');
            $key = $device !== null ? 'tv-dev|'.$device->id : 'tv-ip|'.$request->ip();

            return Limit::perMinute(120)->by($key);
        });

        RateLimiter::for('finance-post', function (Request $request): Limit {
            return Limit::perMinute(30)->by('fin|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('emergency-override', function (Request $request): Limit {
            return Limit::perMinute(10)->by('emg|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('public-booking', function (Request $request): Limit {
            return Limit::perMinutes(10, 8)->by('serambi-booking|'.$request->ip());
        });

        RateLimiter::for('khgt-sync', function (Request $request): Limit {
            $mosqueId = $request->attributes->get('currentMosque')?->id ?? $request->ip();

            return Limit::perMinute(6)->by('khgt|'.$mosqueId);
        });

        RateLimiter::for('display-media', function (Request $request): Limit {
            return Limit::perMinute(240)->by('media|'.$request->ip());
        });

        Gate::define('permission', function (User $user, string $permission, ?Mosque $mosque = null): bool {
            $mosqueId = $mosque?->id ?? request()->attributes->get('currentMosque')?->id;

            return $user->hasPermission($permission, $mosqueId);
        });
    }
}

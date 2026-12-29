<?php

namespace App\Http\Middleware;

use App\Models\Mosque;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SetLocaleMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('masjid.supported_locales', ['id', 'en']);
        $default = (string) config('masjid.default_locale', 'id');

        $locale = $request->hasSession()
            ? ($request->user()?->locale ?? $request->session()->get('locale'))
            : null;

        if (! is_string($locale) || ! in_array($locale, $supported, true)) {
            $mosqueLocale = null;
            try {
                $mosqueLocale = Cache::remember('mdis_default_mosque_locale', 300, static function (): ?string {
                    $val = Mosque::query()
                        ->where('is_active', true)
                        ->orderBy('created_at')
                        ->value('default_language');

                    return is_string($val) ? $val : null;
                });
            } catch (Throwable) {
                $mosqueLocale = null;
            }

            $locale = is_string($mosqueLocale) && in_array($mosqueLocale, $supported, true)
                ? $mosqueLocale
                : $default;
        }

        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}

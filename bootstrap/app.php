<?php

use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Middleware\EnsureActiveMosqueMembership;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = env('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(
                at: $trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies))
            );
        }

        $middleware->encryptCookies(except: [
            'mdis_tv_device_token',
        ]);
        $middleware->append(SecurityHeadersMiddleware::class);
        $middleware->web(append: [
            SetLocaleMiddleware::class,
        ]);

        $middleware->alias([
            'user.active' => EnsureUserIsActive::class,
            'mosque.member' => EnsureActiveMosqueMembership::class,
            'permission' => EnsurePermission::class,
            'tv.device' => AuthenticateTvDevice::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

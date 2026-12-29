<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const DUMMY_PASSWORD_HASH = '$2y$12$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';

    public function __construct(private readonly AuditLogService $audit) {}

    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($credentials['email']));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! $user->is_active) {
            Hash::check($credentials['password'], self::DUMMY_PASSWORD_HASH);
            $authenticated = false;
        } else {
            $authenticated = Auth::attempt(['email' => $email, 'password' => $credentials['password']], $request->boolean('remember'));
        }

        if (! $authenticated) {
            $this->audit->record(
                action: 'auth.login_failed',
                mosqueId: $user?->activeMosque()?->id,
                actorUser: $user,
                after: ['email' => $email],
                request: $request,
            );

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => __('auth.failed')]);
        }

        $request->session()->regenerate(true);
        $request->session()->put('auth_login_at', now()->timestamp);
        $request->session()->put('auth_last_activity', now()->timestamp);

        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit->record(
            action: 'auth.login_succeeded',
            mosqueId: $user->activeMosque()?->id,
            actorUser: $user,
            target: $user,
            request: $request,
        );

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            $this->audit->record(
                action: 'auth.logout',
                mosqueId: $user->activeMosque()?->id,
                actorUser: $user,
                target: $user,
                request: $request,
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

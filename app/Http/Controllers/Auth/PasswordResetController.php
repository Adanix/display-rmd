<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function showForgotForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));
        $status = Password::sendResetLink(['email' => $email]);

        $this->audit->record(
            action: 'auth.password_reset_requested',
            after: ['email' => $email, 'status' => $status],
            request: $request,
        );

        return back()->with('status', __('passwords.sent'));
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $minLength = (int) config('masjid.security.min_password_length', 12);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', "min:{$minLength}", 'confirmed'],
        ]);

        $validated['email'] = strtolower(trim($validated['email']));
        $targetUser = User::query()->where('email', $validated['email'])->first();

        if ($targetUser !== null && ! $targetUser->is_active) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __('passwords.user')]);
        }

        $status = Password::reset(
            $validated,
            function (User $user, string $password) use ($request): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                if (config('session.driver') === 'database') {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }

                $this->audit->record(
                    action: 'auth.password_reset_completed',
                    mosqueId: $user->activeMosque()?->id,
                    actorUser: $user,
                    target: $user,
                    request: $request,
                );
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }

        return redirect()->route('login')->with('status', __($status));
    }
}

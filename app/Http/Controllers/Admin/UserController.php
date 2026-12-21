<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $users = User::query()
            ->whereHas('mosques', fn ($q) => $q->where('mosques.id', $mosque->id))
            ->with(['roles' => fn ($q) => $q->wherePivot('mosque_id', $mosque->id)])
            ->orderBy('name')
            ->get();

        $roles = Role::query()->orderBy('name')->get();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $actor */
        $actor = $request->user();
        $minLength = (int) config('masjid.security.min_password_length', 12);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', "min:{$minLength}"],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['required', 'exists:roles,id'],
            'locale' => ['required', 'in:id,en'],
        ]);

        $newUser = DB::transaction(function () use ($mosque, $validated): User {
            $user = User::query()->create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'locale' => $validated['locale'],
                'is_active' => true,
                'email_verified_at' => now(),
            ]);

            $syncData = [];
            foreach ($validated['role_ids'] as $roleId) {
                $syncData[$roleId] = ['mosque_id' => $mosque->id];
            }
            $user->roles()->sync($syncData);

            return $user;
        });

        $this->audit->record('user.created', $mosque->id, $actor, target: $newUser, after: ['email' => $newUser->email, 'roles' => $validated['role_ids']]);

        return back()->with('status', __('masjid.messages.saved'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['required', Rule::exists('roles', 'id')],
        ]);

        $isActive = $request->boolean('is_active');

        if ($user->id === $actor->id && ! $isActive) {
            return back()->withErrors(['is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $before = ['name' => $user->name, 'is_active' => $user->is_active];

        DB::transaction(function () use ($mosque, $user, $validated, $isActive): void {
            $user->update([
                'name' => trim($validated['name']),
                'is_active' => $isActive,
            ]);

            DB::table('role_user')
                ->where('user_id', $user->id)
                ->where('mosque_id', $mosque->id)
                ->delete();

            foreach ($validated['role_ids'] as $roleId) {
                DB::table('role_user')->insert([
                    'user_id' => $user->id,
                    'role_id' => $roleId,
                    'mosque_id' => $mosque->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (! $isActive) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        });

        $this->audit->record('user.updated', $mosque->id, $actor, target: $user, before: $before, after: ['name' => $user->name, 'is_active' => $isActive, 'roles' => $validated['role_ids']]);

        return back()->with('status', __('masjid.messages.saved'));
    }
}

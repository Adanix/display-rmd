<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUlids, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'locale',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')
            ->withPivot('mosque_id')
            ->withTimestamps();
    }

    public function mosques(): BelongsToMany
    {
        return $this->belongsToMany(Mosque::class, 'role_user')
            ->select('mosques.*')
            ->distinct();
    }

    public function activeMosque(): ?Mosque
    {
        return $this->mosques()
            ->where('mosques.is_active', true)
            ->orderBy('mosques.created_at')
            ->orderBy('mosques.id')
            ->first();
    }

    public function rolesForMosque(string $mosqueId): Collection
    {
        return $this->roles()
            ->wherePivot('mosque_id', $mosqueId)
            ->with('permissions')
            ->get();
    }

    /**
     * Load all granted permission slugs for a mosque in a single query.
     *
     * @return array<string, bool>
     */
    public function permissionMapForMosque(string $mosqueId): array
    {
        if (! $this->is_active) {
            return [];
        }

        $roles = $this->rolesForMosque($mosqueId);
        if ($roles->contains('slug', 'super_admin')) {
            return ['*' => true];
        }

        $map = [];
        foreach ($roles as $role) {
            foreach ($role->permissions as $permission) {
                $map[$permission->slug] = true;
            }
        }

        return $map;
    }

    public function hasRole(string $roleSlug, ?string $mosqueId = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $query = $this->roles()->where('roles.slug', $roleSlug);

        if ($mosqueId !== null) {
            $query->wherePivot('mosque_id', $mosqueId);
        }

        return $query->exists();
    }

    public function isSuperAdmin(?string $mosqueId = null): bool
    {
        return $this->hasRole('super_admin', $mosqueId);
    }

    public function hasPermission(string $permissionSlug, ?string $mosqueId = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin($mosqueId)) {
            return true;
        }

        $query = $this->roles()->whereHas('permissions', function ($builder) use ($permissionSlug): void {
            $builder->where('permissions.slug', $permissionSlug);
        });

        if ($mosqueId !== null) {
            $query->wherePivot('mosque_id', $mosqueId);
        }

        return $query->exists();
    }
}

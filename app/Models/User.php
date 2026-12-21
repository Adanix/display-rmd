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
        'password',
        'locale',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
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
            ->withPivot('role_id')
            ->withTimestamps()
            ->distinct();
    }

    public function activeMosque(): ?Mosque
    {
        return $this->mosques()->where('mosques.is_active', true)->first();
    }

    public function rolesForMosque(string $mosqueId): Collection
    {
        return $this->roles()
            ->wherePivot('mosque_id', $mosqueId)
            ->with('permissions')
            ->get();
    }

    public function hasRole(string $roleSlug, ?string $mosqueId = null): bool
    {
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

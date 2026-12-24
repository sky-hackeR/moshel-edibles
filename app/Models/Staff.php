<?php

namespace App\Models;

use App\Notifications\StaffResetPassword;
use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;


class Staff extends Authenticatable
{
    use Notifiable, SoftDeletes;

    public const DISABLED_PERMISSIONS = [
        'bulk.customers.upload',
        'bulk.customers.preview',
        'bulk.customers.commit',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name', 'email', 'password',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new StaffResetPassword($token));
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }

    public function directPermissions()
    {
        return $this->belongsToMany(Permission::class, 'permission_staff');
    }

    public function hasPermission(string $permission): bool
    {
        if (in_array($permission, self::DISABLED_PERMISSIONS, true)) {
            return false;
        }
        if ($this->directPermissions()->where('name', $permission)->exists()) {
            return true;
        }

        return $this->roles()
            ->whereHas('permissions', function ($query) use ($permission) {
                $query->where('name', $permission);
            })
            ->exists();
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function permissionNames()
    {
        return $this->effectivePermissions()->pluck('name')->values();
    }

    /**
     * Return every permission currently available to this staff account.
     *
     * The relationship data is deliberately read from the database for each
     * request. This keeps an active staff member's menu and dashboard in sync
     * immediately after an administrator changes their roles or direct grants.
     */
    public function effectivePermissions(): Collection
    {
        $this->loadMissing(['roles.permissions', 'directPermissions']);

        return $this->roles
            ->flatMap(fn ($role) => $role->permissions)
            ->merge($this->directPermissions)
            ->reject(fn ($permission) => in_array($permission->name, self::DISABLED_PERMISSIONS, true))
            ->unique('id')
            ->values();
    }

    /**
     * Identify whether an effective permission comes from a role, a direct
     * exception, or both. This is used by the access screen so its checkboxes
     * accurately describe what the staff member can actually do.
     */
    public function permissionSources(): Collection
    {
        $this->loadMissing(['roles.permissions', 'directPermissions']);

        $directPermissionIds = $this->directPermissions->pluck('id')->flip();
        $roleNamesByPermissionId = [];

        foreach ($this->roles as $role) {
            foreach ($role->permissions as $permission) {
                $roleNamesByPermissionId[$permission->id][] = $role->name;
            }
        }

        return $this->effectivePermissions()
            ->mapWithKeys(function ($permission) use ($directPermissionIds, $roleNamesByPermissionId) {
                return [$permission->id => [
                    'direct' => $directPermissionIds->has($permission->id),
                    'roles' => collect($roleNamesByPermissionId[$permission->id] ?? [])->unique()->values(),
                ]];
            });
    }
}

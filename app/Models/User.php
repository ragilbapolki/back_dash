<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'keycloak_id',
        'is_keycloak_user',
        'avatar',
        'phone',
        'address'
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_keycloak_user' => 'boolean',
    ];


    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'user_role',
            'user_id',
            'role_id'
        );
    }

    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            'permission_user',
            'user_id',
            'permission_id'
        )->withPivot('granted');
    }

    // public function getAllPermissions(): array
    // {
    //     $rolePermissions = Permission::whereIn('id', function ($query) {
    //         $query->select('permission_id')
    //             ->from('role_permission')
    //             ->whereIn('role_id', function ($subQuery) {
    //                 $subQuery->select('role_id')
    //                     ->from('user_role')
    //                     ->where('user_id', $this->id);
    //             });
    //     })->pluck('name')->toArray();

    //     $directPermissions = $this->directPermissions()
    //         ->wherePivot('granted', true)
    //         ->pluck('name')
    //         ->toArray();

    //     return array_values(array_unique(
    //         array_merge($rolePermissions, $directPermissions)
    //     ));
    // }

    public function getAllPermissions(): array
    {
        $directPermissions = $this->directPermissions()
            ->wherePivot('granted', true)
            ->pluck('name')
            ->toArray();

        return array_values(array_unique($directPermissions));
    }

    public function hasPermission($permissionName)
    {
        foreach ($this->roles as $role) {
            if ($role->permissions->contains('name', $permissionName)) {
                return true;
            }
        }
        return false;
    }

    public function hasAnyPermission($permissions)
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }
        return false;
    }

    public function hasAllPermissions($permissions)
    {
        foreach ($permissions as $permission) {
            if (!$this->hasPermission($permission)) {
                return false;
            }
        }
        return true;
    }

    public function hasRole($roleName)
    {
        return $this->roles->contains('name', $roleName);
    }

    /**
     * Keycloak mapping relationship
     */
    public function keycloakMapping()
    {
        return $this->hasOne(KeycloakUserMapping::class, 'internal_user_id');
    }

    // public function hasPermission(string $permission): bool
    // {
    //     return in_array($permission, $this->getAllPermissions(), true);
    // }

    public function permissions()
    {
        return $this->hasManyThrough(
            Permission::class,
            Role::class,
            'id', // Foreign key on roles table
            'id', // Foreign key on permissions table
            'id', // Local key on users table
            'id'  // Local key on roles table
        )->distinct();
    }
}

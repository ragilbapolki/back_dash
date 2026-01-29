<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KeycloakRoleMapping extends Model
{
    protected $fillable = [
        'keycloak_role_name',
        'internal_role_id',
        'auto_assign',
        'description',
    ];

    protected $casts = [
        'auto_assign' => 'boolean',
    ];

    public function role()
    {
        return $this->belongsTo(Role::class, 'internal_role_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Keycloak User Mapping Model
class KeycloakUserMapping extends Model
{
    protected $fillable = [
        'keycloak_id',
        'keycloak_username',
        'keycloak_email',
        'keycloak_preferred_username',
        'internal_user_id',
        'auto_created',
        'keycloak_attributes',
        'last_login_at',
    ];

    protected $casts = [
        'auto_created' => 'boolean',
        'keycloak_attributes' => 'array',
        'last_login_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'internal_user_id');
    }
}

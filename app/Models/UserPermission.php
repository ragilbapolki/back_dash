<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
class UserPermission extends Model
{
    protected $table = 'user_permissions';

    protected $fillable = [
        'keycloak_email', 'application_id',
        'is_active', 'granted_by', 'granted_at'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'granted_at' => 'datetime'
    ];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }
}

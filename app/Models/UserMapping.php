<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
class UserMapping extends Model
{
    protected $table = 'user_mappings';

    protected $fillable = [
        'keycloak_email', 'application_id',
        'user', 'notes', 'is_active'
    ];

    protected $casts = [
        'is_active' => 'boolean'
    ];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }
}

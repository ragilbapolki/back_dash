<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Application extends Model
{
    protected $table = 'applications'; // pastikan eksplisit

    protected $fillable = [
        'category_id', 'name', 'description', 'icon_url',
        'app_url', 'sort_order', 'is_active'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer'
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function userPermissions()
    {
        return $this->hasMany(UserPermission::class);
    }

    public function userMappings()
    {
        return $this->hasMany(UserMapping::class);
    }
}

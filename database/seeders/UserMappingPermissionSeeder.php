<?php
// database/seeders/UserMappingPermissionSeeder.php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;

class UserMappingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            [
                'name' => 'view.user.mappings',
                'display_name' => 'View User Mappings',
                'module' => 'user_mappings',
                'description' => 'Can view Keycloak user mappings',
            ],
            [
                'name' => 'create.user.mappings',
                'display_name' => 'Create User Mappings',
                'module' => 'user_mappings',
                'description' => 'Can create new Keycloak user mappings',
            ],
            [
                'name' => 'edit.user.mappings',
                'display_name' => 'Edit User Mappings',
                'module' => 'user_mappings',
                'description' => 'Can edit existing Keycloak user mappings',
            ],
            [
                'name' => 'delete.user.mappings',
                'display_name' => 'Delete User Mappings',
                'module' => 'user_mappings',
                'description' => 'Can delete Keycloak user mappings',
            ],
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission['name']],
                $permission
            );
        }
    }
}

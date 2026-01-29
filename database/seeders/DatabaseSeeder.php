<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        // ===== ROLES =====
        $roles = [
            ['name' => 'superadmin', 'display_name' => 'Super Admin', 'description' => 'Full system access'],
            ['name' => 'admin', 'display_name' => 'Admin', 'description' => 'Administrative access'],
            ['name' => 'manager', 'display_name' => 'Manager', 'description' => 'Manager access'],
            ['name' => 'sales', 'display_name' => 'Sales', 'description' => 'Sales team access'],
            ['name' => 'viewer', 'display_name' => 'Viewer', 'description' => 'View only access'],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['name' => $role['name']], $role);
        }

        // ===== PERMISSIONS =====
        $permissions = [
            ['name' => 'view.dashboard', 'display_name' => 'View Dashboard', 'module' => 'dashboard'],
            ['name' => 'view.dashboard.marketing', 'display_name' => 'View Marketing Dashboard', 'module' => 'dashboard'],
            ['name' => 'view.dashboard.sales', 'display_name' => 'View Sales Dashboard', 'module' => 'dashboard'],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(['name' => $permission['name']], $permission);
        }

        // ===== ROLE → PERMISSION =====
        $rolePermissions = [
            'superadmin' => 'all',
            'admin' => ['view.dashboard', 'view.dashboard.marketing'],
            'sales' => ['view.dashboard.sales'],
            'viewer' => ['view.dashboard'],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::where('name', $roleName)->first();
            if (! $role) continue;

            if ($perms === 'all') {
                $role->permissions()->syncWithoutDetaching(
                    Permission::pluck('id')->toArray()
                );
            } else {
                $ids = Permission::whereIn('name', $perms)->pluck('id')->toArray();
                $role->permissions()->syncWithoutDetaching($ids);
            }
        }

        // ===== KEYCLOAK ROLE MAPPING =====
        $adminRole   = Role::where('name', 'admin')->first();
        $salesRole   = Role::where('name', 'sales')->first();
        $viewerRole  = Role::where('name', 'viewer')->first();
        $managerRole = Role::where('name', 'manager')->first();

        $mappings = [
            ['keycloak_role_name' => 'admin', 'internal_role_id' => $adminRole->id],
            ['keycloak_role_name' => 'sales', 'internal_role_id' => $salesRole->id],
            ['keycloak_role_name' => 'viewer', 'internal_role_id' => $viewerRole->id],
            ['keycloak_role_name' => 'manager', 'internal_role_id' => $managerRole->id],
        ];

        foreach ($mappings as $mapping) {
            DB::table('keycloak_role_mappings')->updateOrInsert(
                ['keycloak_role_name' => $mapping['keycloak_role_name']],
                array_merge($mapping, [
                    'auto_assign' => true,
                    'description' => 'Seeded mapping',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
        }

        $this->command->info('✅ DatabaseSeeder completed');
    }
}

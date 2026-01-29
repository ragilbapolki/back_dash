<?php
// app/Services/KeycloakAuthService.php

namespace App\Services;

use App\Models\User;
use App\Models\KeycloakUserMapping;
use App\Models\KeycloakRoleMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class KeycloakAuthService
{
    /**
     * Sync user dari Keycloak
     */
    public function syncUser($keycloakData)
    {
        DB::beginTransaction();
        try {
            $keycloakId = $keycloakData['sub'];
            $email = $keycloakData['email'];
            $name = $keycloakData['name'] ?? $keycloakData['preferred_username'];
            $username = $keycloakData['preferred_username'] ?? $keycloakData['email'];
            $keycloakRoles = $keycloakData['realm_access']['roles'] ?? [];

            // Cari mapping existing
            $mapping = KeycloakUserMapping::where('keycloak_id', $keycloakId)->first();

            if ($mapping) {
                // Update mapping info
                $mapping->update([
                    'keycloak_username' => $username,
                    'keycloak_email' => $email,
                    'keycloak_preferred_username' => $username,
                    'keycloak_attributes' => $keycloakData,
                    'last_login_at' => now(),
                ]);

                $user = $mapping->user;
            } else {
                // Cari user by email
                $user = User::where('email', $email)->first();

                if (!$user) {
                    // Auto-create user baru
                    $user = User::create([
                        'name' => $name,
                        'email' => $email,
                        'keycloak_id' => $keycloakId,
                        'is_keycloak_user' => true,
                    ]);
                }

                // Buat mapping
                KeycloakUserMapping::create([
                    'keycloak_id' => $keycloakId,
                    'keycloak_username' => $username,
                    'keycloak_email' => $email,
                    'keycloak_preferred_username' => $username,
                    'internal_user_id' => $user->id,
                    'auto_created' => true,
                    'keycloak_attributes' => $keycloakData,
                    'last_login_at' => now(),
                ]);
            }

            // Sync roles dari Keycloak ke internal roles
            $this->syncRoles($user, $keycloakRoles);

            DB::commit();
            return $user->load('roles');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Keycloak sync error: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Sync roles dari Keycloak ke user
     */
    private function syncRoles($user, $keycloakRoles)
    {
        // Ambil mapping roles yang auto_assign = true
        $roleMappings = KeycloakRoleMapping::where('auto_assign', true)
            ->whereIn('keycloak_role_name', $keycloakRoles)
            ->get();

        $internalRoleIds = $roleMappings->pluck('internal_role_id')->toArray();

        if (!empty($internalRoleIds)) {
            // Sync roles ke user
            $user->roles()->sync($internalRoleIds);
        }
    }

    /**
     * Get user permissions
     */
    public function getUserPermissions($user)
    {
        return $user->getAllPermissions();
    }

    /**
     * Tentukan default dashboard berdasarkan permission
     */
    public function getDefaultDashboard($permissions)
    {
        // Priority dashboard berdasarkan permission
        $dashboardMap = [
            'view.dashboard.marketing' => '/dashboard/marketing/maps',
            'view.dashboard.sales' => '/dashboard/sales',
            'view.dashboard' => '/admin/dashboard',
        ];

        foreach ($dashboardMap as $permission => $route) {
            if (in_array($permission, $permissions)) {
                return $route;
            }
        }

        return '/admin/dashboard';
    }
}

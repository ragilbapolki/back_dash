<?php
// app/Http/Controllers/Api/KeycloakAuthController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\KeycloakAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class KeycloakAuthController extends Controller
{
    protected $keycloakService;

    public function __construct(KeycloakAuthService $keycloakService)
    {
        $this->keycloakService = $keycloakService;
    }

    public function verify(Request $request)
    {
        try {
            $keycloakData = [
                'sub' => $request->input('keycloak_sub'),
                'email' => $request->input('email'),
                'name' => $request->input('name'),
                'preferred_username' => $request->input('preferred_username'),
                'realm_access' => [
                    'roles' => $request->input('realm_roles', [])
                ]
            ];

            // Sync user dan roles
            $user = $this->keycloakService->syncUser($keycloakData);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak dapat dibuat atau ditemukan'
                ], 404);
            }

            // Get permissions
            $permissions = $this->keycloakService->getUserPermissions($user);

            // Get default dashboard
            $defaultRoute = $this->keycloakService->getDefaultDashboard($permissions);

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'permissions' => $permissions,
                    'default_route' => $defaultRoute,
                    'roles' => $user->roles->pluck('name')->toArray(),
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Keycloak verify error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }
}

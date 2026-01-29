<?php

namespace App\Services;

use App\Models\User;
use App\Models\KeycloakUserMapping;
use App\Models\KeycloakRoleMapping;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class KeycloakService
{
    protected $baseUrl;
    protected $realm;
    protected $clientId;
    protected $clientSecret;

    public function __construct()
    {
        $this->baseUrl = config('keycloak.base_url');
        $this->realm = config('keycloak.realm');
        $this->clientId = config('keycloak.client_id');
        $this->clientSecret = config('keycloak.client_secret');
    }

    /**
     * Verify Keycloak token and get user info
     */
    public function verifyToken($token)
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])->get("{$this->baseUrl}/realms/{$this->realm}/protocol/openid-connect/userinfo");

            if ($response->successful()) {
                return $response->json();
            }

            return null;
        } catch (\Exception $e) {
            Log::error('Keycloak token verification failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get user roles from Keycloak
     */
    public function getUserRoles($token)
    {
        try {
            // Decode JWT to get roles
            $tokenParts = explode('.', $token);
            if (count($tokenParts) !== 3) {
                return [];
            }

            $payload = json_decode(base64_decode($tokenParts[1]), true);

            // Extract roles from different possible locations in token
            $roles = [];

            // Realm roles
            if (isset($payload['realm_access']['roles'])) {
                $roles = array_merge($roles, $payload['realm_access']['roles']);
            }

            // Resource/Client roles
            if (isset($payload['resource_access'][$this->clientId]['roles'])) {
                $roles = array_merge($roles, $payload['resource_access'][$this->clientId]['roles']);
            }

            // Custom attribute roles
            if (isset($payload['roles'])) {
                $roles = array_merge($roles, (array) $payload['roles']);
            }

            return array_unique($roles);
        } catch (\Exception $e) {
            Log::error('Failed to extract roles from Keycloak token: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Find or create internal user from Keycloak user info
     */
    public function findOrCreateUser($keycloakUserInfo, $keycloakRoles = [])
    {
        $keycloakId = $keycloakUserInfo['sub'] ?? null;
        $email = $keycloakUserInfo['email'] ?? null;
        $username = $keycloakUserInfo['preferred_username'] ?? $email;
        $name = $keycloakUserInfo['name'] ?? $username;

        if (!$keycloakId || !$email) {
            throw new \Exception('Invalid Keycloak user info: missing ID or email');
        }

        // Try to find existing mapping
        $mapping = KeycloakUserMapping::where('keycloak_id', $keycloakId)->first();

        if ($mapping && $mapping->internal_user_id) {
            // Mapping exists, get internal user
            $user = User::find($mapping->internal_user_id);

            if ($user) {
                // Update mapping info
                $mapping->update([
                    'keycloak_email' => $email,
                    'keycloak_username' => $username,
                    'keycloak_attributes' => $keycloakUserInfo,
                    'last_login_at' => now(),
                ]);

                // Sync roles from Keycloak
                $this->syncUserRoles($user, $keycloakRoles);

                return $user;
            }
        }

        // No mapping found, try to find user by email
        $user = User::where('email', $email)->first();

        if (!$user) {
            // Try to find by keycloak_id
            $user = User::where('keycloak_id', $keycloakId)->first();
        }

        if ($user) {
            // User exists, create/update mapping
            $this->createOrUpdateMapping($user, $keycloakUserInfo);
            $this->syncUserRoles($user, $keycloakRoles);
            return $user;
        }

        // User doesn't exist, check if auto-creation is enabled
        if (config('keycloak.auto_create_users', false)) {
            return $this->createUserFromKeycloak($keycloakUserInfo, $keycloakRoles);
        }

        throw new \Exception('User not found and auto-creation is disabled. Please contact administrator to map your Keycloak account.');
    }

    /**
     * Create internal user from Keycloak info
     */
    protected function createUserFromKeycloak($keycloakUserInfo, $keycloakRoles = [])
    {
        $keycloakId = $keycloakUserInfo['sub'];
        $email = $keycloakUserInfo['email'];
        $username = $keycloakUserInfo['preferred_username'] ?? $email;
        $name = $keycloakUserInfo['name'] ?? $username;

        // Create internal user
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'keycloak_id' => $keycloakId,
            'is_keycloak_user' => true,
            'password' => null, // No password for Keycloak users
        ]);

        // Create mapping
        KeycloakUserMapping::create([
            'keycloak_id' => $keycloakId,
            'keycloak_username' => $username,
            'keycloak_email' => $email,
            'keycloak_preferred_username' => $username,
            'internal_user_id' => $user->id,
            'auto_created' => true,
            'keycloak_attributes' => $keycloakUserInfo,
            'last_login_at' => now(),
        ]);

        // Assign default role for new users
        $defaultRole = config('keycloak.default_role', 'viewer');
        $user->assignRole($defaultRole);

        // Sync roles from Keycloak
        $this->syncUserRoles($user, $keycloakRoles);

        Log::info("Auto-created user from Keycloak: {$user->email}");

        return $user;
    }

    /**
     * Create or update Keycloak mapping for existing user
     */
    protected function createOrUpdateMapping($user, $keycloakUserInfo)
    {
        $keycloakId = $keycloakUserInfo['sub'];
        $email = $keycloakUserInfo['email'];
        $username = $keycloakUserInfo['preferred_username'] ?? $email;

        KeycloakUserMapping::updateOrCreate(
            ['keycloak_id' => $keycloakId],
            [
                'keycloak_username' => $username,
                'keycloak_email' => $email,
                'keycloak_preferred_username' => $username,
                'internal_user_id' => $user->id,
                'keycloak_attributes' => $keycloakUserInfo,
                'last_login_at' => now(),
            ]
        );

        // Update user's Keycloak info
        $user->update([
            'keycloak_id' => $keycloakId,
            'is_keycloak_user' => true,
        ]);
    }

    /**
     * Sync user roles from Keycloak
     */
    protected function syncUserRoles($user, $keycloakRoles)
    {
        if (empty($keycloakRoles)) {
            return;
        }

        $internalRoleIds = [];

        foreach ($keycloakRoles as $keycloakRole) {
            $mapping = KeycloakRoleMapping::where('keycloak_role_name', $keycloakRole)
                ->where('auto_assign', true)
                ->first();

            if ($mapping) {
                $internalRoleIds[] = $mapping->internal_role_id;
            }
        }

        if (!empty($internalRoleIds)) {
            // Only sync roles that are mapped from Keycloak
            // Keep manually assigned roles intact
            $currentRoleIds = $user->roles()->pluck('roles.id')->toArray();

            // Get manually assigned roles (not from Keycloak)
            $manualRoleIds = array_diff($currentRoleIds, $internalRoleIds);

            // Merge manual and Keycloak roles
            $allRoleIds = array_unique(array_merge($manualRoleIds, $internalRoleIds));

            $user->roles()->sync($allRoleIds);

            Log::info("Synced Keycloak roles for user {$user->email}: " . implode(', ', $keycloakRoles));
        }
    }

    /**
     * Manual mapping: Link Keycloak user to existing internal user
     */
    public function mapKeycloakToInternalUser($keycloakEmail, $internalUserId)
    {
        $internalUser = User::findOrFail($internalUserId);

        // Find Keycloak user by email (this requires admin token)
        // For now, we create a pending mapping
        KeycloakUserMapping::updateOrCreate(
            ['keycloak_email' => $keycloakEmail],
            [
                'internal_user_id' => $internalUser->id,
                'auto_created' => false,
            ]
        );

        return true;
    }

    /**
     * Get internal user from Keycloak token
     */
    public function getUserFromToken($token)
    {
        // Verify token and get user info
        $keycloakUserInfo = $this->verifyToken($token);

        if (!$keycloakUserInfo) {
            throw new \Exception('Invalid Keycloak token');
        }

        // Get user roles
        $keycloakRoles = $this->getUserRoles($token);

        // Find or create user
        $user = $this->findOrCreateUser($keycloakUserInfo, $keycloakRoles);

        return $user;
    }
}

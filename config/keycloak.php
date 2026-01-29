<?php

// config/keycloak.php

return [
    /*
    |--------------------------------------------------------------------------
    | Keycloak Server Configuration
    |--------------------------------------------------------------------------
    */
    'base_url' => env('KEYCLOAK_BASE_URL', 'http://localhost:8080'),

    'realm' => env('KEYCLOAK_REALM', 'company-apps'),

    'client_id' => env('KEYCLOAK_CLIENT_ID', 'dashboard-app'),

    'client_secret' => env('KEYCLOAK_CLIENT_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Auto Create Users
    |--------------------------------------------------------------------------
    | If true, users will be automatically created in the internal database
    | when they login via Keycloak for the first time.
    | If false, users must be manually mapped by admin.
    */
    'auto_create_users' => env('KEYCLOAK_AUTO_CREATE_USERS', false),

    /*
    |--------------------------------------------------------------------------
    | Default Role for New Users
    |--------------------------------------------------------------------------
    | The default role assigned to auto-created users
    */
    'default_role' => env('KEYCLOAK_DEFAULT_ROLE', 'viewer'),

    /*
    |--------------------------------------------------------------------------
    | Role Sync Strategy
    |--------------------------------------------------------------------------
    | How to sync roles from Keycloak:
    | - 'override': Keycloak roles override internal roles completely
    | - 'merge': Keycloak roles are merged with internal roles
    | - 'manual': Roles are not synced automatically
    */
    'role_sync_strategy' => env('KEYCLOAK_ROLE_SYNC_STRATEGY', 'merge'),

    /*
    |--------------------------------------------------------------------------
    | Allowed Keycloak Roles
    |--------------------------------------------------------------------------
    | Only these Keycloak roles will be synced. Leave empty to sync all roles.
    */
    'allowed_roles' => env('KEYCLOAK_ALLOWED_ROLES', ''),

    /*
    |--------------------------------------------------------------------------
    | Token Verification
    |--------------------------------------------------------------------------
    */
    'verify_token' => env('KEYCLOAK_VERIFY_TOKEN', true),

    'cache_public_key' => env('KEYCLOAK_CACHE_PUBLIC_KEY', true),

    'public_key_cache_time' => env('KEYCLOAK_PUBLIC_KEY_CACHE_TIME', 3600), // 1 hour
];

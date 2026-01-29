<?php

// ====================================
// FILE: app/Http/Middleware/KeycloakAuth.php
// Middleware untuk validasi JWT token dari Keycloak
// ====================================
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Exception;

class KeycloakAuth
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        try {
            // Ambil token dari header
            $token = $this->getBearerToken($request);

            if (!$token) {
                return response()->json([
                    'success' => false,
                    'message' => 'Token tidak ditemukan'
                ], 401);
            }

            // Decode token tanpa verifikasi (untuk development)
            // Untuk production, harus verify dengan public key dari Keycloak
            $decoded = JWT::decode($token, new Key('', 'HS256'));

            // Atau gunakan public key dari Keycloak (RECOMMENDED untuk production)
            // $publicKey = $this->getKeycloakPublicKey();
            // $decoded = JWT::decode($token, new Key($publicKey, 'RS256'));

            // Simpan user info ke request
            $request->merge([
                'user' => (object) [
                    'email' => $decoded->email ?? null,
                    'name' => $decoded->name ?? $decoded->preferred_username ?? 'User',
                    'sub' => $decoded->sub ?? null,
                    'roles' => $decoded->realm_access->roles ?? []
                ]
            ]);

            return $next($request);

        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Token tidak valid: ' . $e->getMessage()
            ], 401);
        }
    }

    /**
     * Get Bearer token from request header
     */
    private function getBearerToken(Request $request)
    {
        $header = $request->header('Authorization', '');

        if (preg_match('/Bearer\s+(.*)$/i', $header, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Get Keycloak public key untuk verify JWT
     * Public key bisa di-cache untuk performance
     */
    private function getKeycloakPublicKey()
    {
        // Ambil dari cache jika ada
        $cacheKey = 'keycloak_public_key';

        if (cache()->has($cacheKey)) {
            return cache($cacheKey);
        }

        // Fetch dari Keycloak
        $keycloakUrl = env('KEYCLOAK_URL');
        $realm = env('KEYCLOAK_REALM');
        $url = "{$keycloakUrl}/realms/{$realm}";

        try {
            $response = file_get_contents($url);
            $data = json_decode($response, true);

            $publicKey = "-----BEGIN PUBLIC KEY-----\n"
                       . $data['public_key']
                       . "\n-----END PUBLIC KEY-----";

            // Cache selama 24 jam
            cache([$cacheKey => $publicKey], now()->addHours(24));

            return $publicKey;

        } catch (Exception $e) {
            throw new Exception('Gagal mengambil public key dari Keycloak: ' . $e->getMessage());
        }
    }
}

// ====================================
// FILE: app/Http/Kernel.php
// Register middleware
// ====================================
namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's route middleware.
     */
    protected $middlewareAliases = [
        // ... middleware lainnya
        'keycloak.auth' => \App\Http\Middleware\KeycloakAuth::class,
    ];
}

// ====================================
// FILE: routes/api.php (UPDATE)
// Gunakan middleware keycloak.auth
// ====================================
use App\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['keycloak.auth'])->prefix('portal')->group(function () {
    Route::get('/my-applications', [PortalController::class, 'getMyApplications']);
    Route::get('/user-mapping/{applicationId}', [PortalController::class, 'getUserMapping']);
    Route::get('/categories', [PortalController::class, 'getCategories']);
});

// ====================================
// FILE: composer.json (tambahkan package)
// ====================================
/*
{
    "require": {
        "php": "^8.1",
        "laravel/framework": "^10.0",
        "firebase/php-jwt": "^6.10"
    }
}

# Install via composer
composer require firebase/php-jwt
*/

// ====================================
// FILE: .env (tambahkan config Keycloak)
// ====================================
/*
KEYCLOAK_URL=https://your-keycloak-server.com
KEYCLOAK_REALM=your-realm
KEYCLOAK_CLIENT_ID=portal-wismilak
KEYCLOAK_CLIENT_SECRET=your-client-secret
*/

// ====================================
// ALTERNATIVE: Menggunakan Laravel Sanctum + Keycloak
// Jika ingin lebih terintegrasi dengan Laravel
// ====================================
/*
1. Install Laravel Sanctum:
   composer require laravel/sanctum
   php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
   php artisan migrate

2. Buat Custom Guard untuk Keycloak di config/auth.php:

'guards' => [
    'keycloak' => [
        'driver' => 'keycloak',
        'provider' => 'users',
    ],
],

3. Buat Custom User Provider untuk Keycloak
4. Route menggunakan: Route::middleware(['auth:keycloak'])
*/

// ====================================
// FILE: app/Providers/AuthServiceProvider.php
// Custom Auth Guard untuk Keycloak (ALTERNATIVE)
// ====================================
namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use App\Auth\KeycloakGuard;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        Auth::extend('keycloak', function ($app, $name, array $config) {
            return new KeycloakGuard(
                Auth::createUserProvider($config['provider']),
                $app->make('request')
            );
        });
    }
}

// ====================================
// FILE: app/Auth/KeycloakGuard.php
// Custom Guard Implementation
// ====================================
namespace App\Auth;

use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class KeycloakGuard implements Guard
{
    protected $provider;
    protected $request;
    protected $user;

    public function __construct(UserProvider $provider, Request $request)
    {
        $this->provider = $provider;
        $this->request = $request;
    }

    public function check()
    {
        return !is_null($this->user());
    }

    public function guest()
    {
        return !$this->check();
    }

    public function user()
    {
        if (!is_null($this->user)) {
            return $this->user;
        }

        $token = $this->getTokenFromRequest();

        if (!$token) {
            return null;
        }

        try {
            $decoded = JWT::decode($token, new Key(env('KEYCLOAK_PUBLIC_KEY', ''), 'RS256'));

            $this->user = (object) [
                'id' => $decoded->sub,
                'email' => $decoded->email ?? null,
                'name' => $decoded->name ?? $decoded->preferred_username ?? 'User',
                'roles' => $decoded->realm_access->roles ?? []
            ];

            return $this->user;

        } catch (\Exception $e) {
            return null;
        }
    }

    public function id()
    {
        return $this->user() ? $this->user()->id : null;
    }

    public function validate(array $credentials = [])
    {
        return false;
    }

    public function hasUser()
    {
        return !is_null($this->user);
    }

    public function setUser($user)
    {
        $this->user = $user;
        return $this;
    }

    private function getTokenFromRequest()
    {
        $header = $this->request->header('Authorization', '');

        if (preg_match('/Bearer\s+(.*)$/i', $header, $matches)) {
            return $matches[1];
        }

        return null;
    }
}

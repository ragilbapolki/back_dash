<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\KeycloakAuth;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        // ❌ Hapus CORS bawaan
        $middleware->remove([
            \Illuminate\Http\Middleware\HandleCors::class,
        ]);

        // ✅ CORS custom
        $middleware->api(append: [
            \App\Http\Middleware\ForceCleanCors::class,
        ]);

        // ✅ CSRF exception untuk API
        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);

        // 🔥 INI YANG PALING PENTING
        // DAFTARKAN ALIAS MIDDLEWARE
        $middleware->alias([
            'keycloak.auth' => KeycloakAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();

<?php
// routes/api.php

use App\Http\Controllers\Api\KeycloakAuthController;
use App\Http\Controllers\Api\KeycloakUserMappingController;
use App\Http\Controllers\Api\UserPermissionController;

Route::post('/auth/keycloak/verify', [KeycloakAuthController::class, 'verify']);

Route::prefix('admin')->group(function () {
    Route::prefix('keycloak-mappings')->group(function () {
        Route::get('/', [KeycloakUserMappingController::class, 'index']);
        Route::get('/internal-users', [KeycloakUserMappingController::class, 'getInternalUsers']);
        Route::get('/{id}', [KeycloakUserMappingController::class, 'show']);
        Route::post('/', [KeycloakUserMappingController::class, 'store']);
        Route::put('/{id}', [KeycloakUserMappingController::class, 'update']);
        Route::delete('/{id}', [KeycloakUserMappingController::class, 'destroy']);
        Route::post('/{id}/sync', [KeycloakUserMappingController::class, 'sync']);
    });
});
Route::prefix('users')->group(function () {
    Route::get('/', [UserPermissionController::class, 'getUsers']);
    Route::get('/{userId}/permissions', [UserPermissionController::class, 'getUserPermissions']);
    Route::post('/{userId}/permissions', [UserPermissionController::class, 'updateUserPermissions']);
});

Route::prefix('permissions')->group(function () {
    Route::get('/', [UserPermissionController::class, 'getPermissions']);
    Route::get('/stats', [UserPermissionController::class, 'getPermissionStats']);
    Route::post('/batch-update', [UserPermissionController::class, 'batchUpdatePermissions']);
    Route::post('/clone', [UserPermissionController::class, 'clonePermissions']);
});

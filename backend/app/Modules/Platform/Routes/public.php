<?php

use App\Modules\Platform\Http\Controllers\PlatformController;
use Illuminate\Support\Facades\Route;

// Espace Superadmin : connecté, sans structure active.
Route::middleware(['auth:sanctum', 'platform'])->prefix('admin')->group(function () {
    Route::get('/structures', [PlatformController::class, 'structures']);
    Route::post('/structures', [PlatformController::class, 'storeStructure']);
    Route::put('/structures/{id}', [PlatformController::class, 'updateStructure']);
    Route::post('/structures/{id}/admins', [PlatformController::class, 'addAdmin']);
    Route::post('/structures/{id}/support', [PlatformController::class, 'startSupport']);
    Route::delete('/structures/{id}/support', [PlatformController::class, 'endSupport']);
    Route::get('/users', [PlatformController::class, 'users']);
    Route::put('/users/{id}', [PlatformController::class, 'updateUser']);
    Route::post('/users/{id}/reset-password', [PlatformController::class, 'resetPassword']);
    Route::get('/support', [PlatformController::class, 'supportLog']);
});

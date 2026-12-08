<?php

use App\Modules\Core\Http\Controllers\AlertController;
use App\Modules\Core\Http\Controllers\DashboardController;
use App\Modules\Core\Http\Controllers\FileController;
use App\Modules\Core\Http\Controllers\StructureController;
use App\Modules\Core\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Routes protégées : connexion + structure active (voir ModuleServiceProvider).

Route::get('/structure', [StructureController::class, 'show']);
Route::get('/structure/images/{kind}', [StructureController::class, 'image']);
Route::get('/alerts', [AlertController::class, 'index']);
Route::get('/dashboard', [DashboardController::class, 'index']);
Route::get('/search', [DashboardController::class, 'search']);

Route::post('/files', [FileController::class, 'store']);
Route::get('/files/{id}', [FileController::class, 'show']);

Route::middleware('structure.role:admin')->group(function () {
    Route::put('/structure', [StructureController::class, 'update']);
    Route::post('/structure/images/{kind}', [StructureController::class, 'uploadImage']);
    Route::delete('/structure/images/{kind}', [StructureController::class, 'deleteImage']);
    Route::apiResource('users', UserController::class);
    Route::get('/support-sessions', [StructureController::class, 'supportSessions']);
});

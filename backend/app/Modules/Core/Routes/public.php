<?php

use App\Modules\Core\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// Routes sans structure active : connexion et session.
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
});

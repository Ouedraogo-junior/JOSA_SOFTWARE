<?php

use App\Modules\Core\Http\Controllers\CurrentStructureController;
use Illuminate\Support\Facades\Route;

// Routes protégées : connexion + structure active (voir ModuleServiceProvider).
Route::get('/structure', CurrentStructureController::class);

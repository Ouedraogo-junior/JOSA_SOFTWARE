<?php

use App\Modules\Settings\Http\Controllers\AdminPieceTypeController;
use App\Modules\Settings\Http\Controllers\BankController;
use App\Modules\Settings\Http\Controllers\ExpenseCategoryController;
use App\Modules\Settings\Http\Controllers\ProcedureTypeController;
use App\Modules\Settings\Http\Controllers\SalutationController;
use App\Modules\Settings\Http\Controllers\SettingsController;
use App\Modules\Settings\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', [SettingsController::class, 'show']);
Route::put('/settings', [SettingsController::class, 'update'])->middleware('structure.role:admin');

// Listes : lecture par tous (menus déroulants), écriture par l'administrateur (contrôlée dans les contrôleurs).
Route::post('/banks/quick', [BankController::class, 'quickAdd']);
Route::apiResource('banks', BankController::class);
Route::apiResource('units', UnitController::class);
Route::apiResource('salutations', SalutationController::class);
Route::apiResource('procedure-types', ProcedureTypeController::class);
Route::apiResource('expense-categories', ExpenseCategoryController::class);
Route::apiResource('admin-piece-types', AdminPieceTypeController::class);

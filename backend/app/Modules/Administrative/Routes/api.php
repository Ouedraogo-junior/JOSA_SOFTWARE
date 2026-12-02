<?php

use App\Modules\Administrative\Http\Controllers\CompanyAdminPieceController;
use App\Modules\Administrative\Http\Controllers\LitigationController;
use App\Modules\Administrative\Http\Controllers\StaffMemberController;
use Illuminate\Support\Facades\Route;

// Dossier administratif : lecture par tous, écriture par l'administrateur (contrôlée dans les contrôleurs).
Route::get('/company-admin-pieces/overview', [CompanyAdminPieceController::class, 'overview']);
Route::apiResource('company-admin-pieces', CompanyAdminPieceController::class);
Route::apiResource('staff', StaffMemberController::class);
Route::apiResource('litigations', LitigationController::class);

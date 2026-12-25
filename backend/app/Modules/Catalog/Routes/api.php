<?php

use App\Modules\Catalog\Http\Controllers\ClientController;
use App\Modules\Catalog\Http\Controllers\CompetitorController;
use App\Modules\Catalog\Http\Controllers\ContractingAuthorityController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

// Catalogue : lecture et écriture ouvertes aux agents et à l'administrateur.
Route::get('/products/categories', [ProductController::class, 'categories']);
Route::post('/products/bulk', [ProductController::class, 'bulk']);
Route::apiResource('products', ProductController::class);
Route::apiResource('authorities', ContractingAuthorityController::class);
Route::apiResource('clients', ClientController::class);
Route::apiResource('competitors', CompetitorController::class);

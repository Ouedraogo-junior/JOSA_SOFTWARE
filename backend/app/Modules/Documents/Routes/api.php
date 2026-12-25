<?php

use App\Modules\Documents\Http\Controllers\DocumentTemplateController;
use App\Modules\Documents\Http\Controllers\MarketDocumentController;
use Illuminate\Support\Facades\Route;

Route::get('/document-templates/catalog', [DocumentTemplateController::class, 'catalog']);
Route::apiResource('document-templates', DocumentTemplateController::class);

Route::get('/markets/{id}/documents', [MarketDocumentController::class, 'index']);
Route::get('/markets/{id}/documents/{type}', [MarketDocumentController::class, 'show']);
Route::put('/markets/{id}/documents/{type}', [MarketDocumentController::class, 'update']);
Route::delete('/markets/{id}/documents/{type}', [MarketDocumentController::class, 'destroy']);
Route::put('/markets/{id}/documents/{type}/file', [MarketDocumentController::class, 'attach']);
Route::delete('/markets/{id}/documents/{type}/file', [MarketDocumentController::class, 'detach']);

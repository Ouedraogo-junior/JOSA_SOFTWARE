<?php

use App\Modules\Markets\Http\Controllers\MarketAdminPieceController;
use App\Modules\Markets\Http\Controllers\MarketAwardController;
use App\Modules\Markets\Http\Controllers\MarketBidController;
use App\Modules\Markets\Http\Controllers\MarketController;
use App\Modules\Markets\Http\Controllers\MarketExecutionController;
use App\Modules\Markets\Http\Controllers\MarketFileController;
use App\Modules\Markets\Http\Controllers\MarketLotController;
use App\Modules\Markets\Http\Controllers\MarketStepController;
use Illuminate\Support\Facades\Route;

// Marchés publics : agents et administrateur ; suppression et étapes 10 à 12 réservées à l'administrateur.
Route::get('/markets/statuses', [MarketController::class, 'statuses']);
Route::apiResource('markets', MarketController::class);
Route::put('/markets/{id}/steps/{step}', [MarketStepController::class, 'update']);
Route::post('/markets/{id}/lots', [MarketLotController::class, 'store']);
Route::put('/markets/{id}/lots/{lot}', [MarketLotController::class, 'update']);
Route::delete('/markets/{id}/lots/{lot}', [MarketLotController::class, 'destroy']);
Route::post('/markets/{id}/files', [MarketFileController::class, 'store']);
Route::delete('/markets/{id}/files/{file}', [MarketFileController::class, 'destroy']);
Route::put('/markets/{id}/bids/{lot}', [MarketBidController::class, 'update']);
Route::put('/markets/{id}/admin-pieces', [MarketAdminPieceController::class, 'update']);
Route::post('/markets/{id}/proforma', [MarketAwardController::class, 'proforma']);
Route::post('/markets/{id}/registration/validate', [MarketAwardController::class, 'validateRegistration']);
Route::delete('/markets/{id}/registration/validate', [MarketAwardController::class, 'cancelRegistration']);
Route::post('/markets/{id}/deliveries', [MarketExecutionController::class, 'storeDelivery']);
Route::put('/markets/{id}/deliveries/{delivery}', [MarketExecutionController::class, 'updateDelivery']);
Route::delete('/markets/{id}/deliveries/{delivery}', [MarketExecutionController::class, 'destroyDelivery']);
Route::post('/markets/{id}/invoice', [MarketExecutionController::class, 'invoice']);
Route::post('/markets/{id}/receipts', [MarketExecutionController::class, 'storeReceipt']);
Route::delete('/markets/{id}/receipts/{receipt}', [MarketExecutionController::class, 'destroyReceipt']);
Route::post('/markets/{id}/receipts/{receipt}/validate', [MarketExecutionController::class, 'validateReceipt']);
Route::delete('/markets/{id}/receipts/{receipt}/validate', [MarketExecutionController::class, 'unvalidateReceipt']);
Route::delete('/markets/{id}/close', [MarketExecutionController::class, 'reopen']);

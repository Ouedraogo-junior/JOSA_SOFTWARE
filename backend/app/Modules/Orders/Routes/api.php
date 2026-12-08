<?php

use App\Modules\Orders\Http\Controllers\OrderController;
use App\Modules\Orders\Http\Controllers\OrderFlowController;
use Illuminate\Support\Facades\Route;

// Marchés privés : commandes des clients. Validation des encaissements et suppression : administrateur.
Route::get('/orders/statuses', [OrderController::class, 'statuses']);
Route::apiResource('orders', OrderController::class);
Route::post('/orders/{id}/proforma', [OrderFlowController::class, 'proforma']);
Route::post('/orders/{id}/confirm', [OrderFlowController::class, 'confirm']);
Route::delete('/orders/{id}/confirm', [OrderFlowController::class, 'unconfirm']);
Route::post('/orders/{id}/deliveries', [OrderFlowController::class, 'storeDelivery']);
Route::put('/orders/{id}/deliveries/{delivery}', [OrderFlowController::class, 'updateDelivery']);
Route::delete('/orders/{id}/deliveries/{delivery}', [OrderFlowController::class, 'destroyDelivery']);
Route::post('/orders/{id}/invoice', [OrderFlowController::class, 'invoice']);
Route::post('/orders/{id}/receipts', [OrderFlowController::class, 'storeReceipt']);
Route::delete('/orders/{id}/receipts/{receipt}', [OrderFlowController::class, 'destroyReceipt']);
Route::post('/orders/{id}/receipts/{receipt}/validate', [OrderFlowController::class, 'validateReceipt']);
Route::delete('/orders/{id}/receipts/{receipt}/validate', [OrderFlowController::class, 'unvalidateReceipt']);
Route::post('/orders/{id}/cancel', [OrderFlowController::class, 'cancel']);
Route::delete('/orders/{id}/cancel', [OrderFlowController::class, 'reopen']);
Route::get('/orders/{id}/documents', [OrderFlowController::class, 'documents']);
Route::get('/orders/{id}/documents/{type}', [OrderFlowController::class, 'document']);

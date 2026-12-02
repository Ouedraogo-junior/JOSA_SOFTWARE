<?php

use App\Modules\Expenses\Http\Controllers\ExpenseController;
use Illuminate\Support\Facades\Route;

// Demandes par tous ; approbation, rejet et paiement par l'administrateur (contrôlés dans le contrôleur).
Route::get('/expenses/summary', [ExpenseController::class, 'summary']);
Route::get('/expenses/subjects', [ExpenseController::class, 'subjects']);
Route::post('/expenses/{id}/approve', [ExpenseController::class, 'approve']);
Route::post('/expenses/{id}/reject', [ExpenseController::class, 'reject']);
Route::post('/expenses/{id}/pay', [ExpenseController::class, 'pay']);
Route::apiResource('expenses', ExpenseController::class);

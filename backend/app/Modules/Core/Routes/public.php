<?php

use App\Modules\Core\Http\Controllers\AuthController;
use App\Modules\Core\Http\Controllers\StructureController;
use Illuminate\Support\Facades\Route;

// Routes sans structure active : connexion et session.
Route::post('/login', [AuthController::class, 'login']);

// Logo, en-tête et pied de page : publics (imprimés sur chaque document), adresse non devinable (empreinte du fichier).
// Ils s'affichent ainsi partout : aperçu, impression, fichier Word ouvert hors de l'application.
Route::get('/branding/{structure}/{kind}/{version}', [StructureController::class, 'branding'])
    ->whereNumber('structure')->whereIn('kind', ['logo', 'header', 'footer'])->where('version', '[a-f0-9]{8}');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me/password', [AuthController::class, 'changePassword']);
    Route::post('/logout', [AuthController::class, 'logout']);
});

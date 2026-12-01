<?php

use Illuminate\Support\Facades\Route;

// L'interface est l'application React (dossier frontend/). Le serveur n'expose que l'API.
Route::get('/', fn () => response()->json([
    'application' => config('app.name'),
    'api' => url('/api'),
]));

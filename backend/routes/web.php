<?php

use Illuminate\Support\Facades\Route;

/*
 * L'interface React (frontend/) est construite dans public/ (deploy/build-frontend.sh) :
 * même domaine que l'API, donc cookies de session Sanctum sans configuration CORS.
 * Toute adresse qui n'est ni un fichier, ni l'API, renvoie l'application (routes gérées par React).
 * En développement, l'interface tourne sur Vite (localhost:5173) : ce serveur n'expose que l'API.
 */
Route::get('/{path?}', function () {
    $spa = public_path('index.html');
    if (! is_file($spa)) {
        return response()->json(['application' => config('app.name'), 'api' => url('/api')]);
    }

    return response(file_get_contents($spa), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        // index.html ne doit jamais être mis en cache : il désigne les fichiers de la dernière version.
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
})->where('path', '^(?!api/|api$|sanctum/|up$).*$');

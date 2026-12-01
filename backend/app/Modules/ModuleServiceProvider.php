<?php

namespace App\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base de tous les modules.
 *
 * Chaque module vit dans app/Modules/<Nom> et peut contenir :
 * - Database/Migrations : chargées automatiquement ;
 * - Routes/api.php : routes protégées (connexion + structure active), préfixe /api ;
 * - Routes/public.php : routes sans connexion, préfixe /api.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Dossier du module, déduit de l'emplacement du fournisseur. */
    protected function modulePath(string $path = ''): string
    {
        $dir = dirname((new \ReflectionClass(static::class))->getFileName());

        return $path === '' ? $dir : $dir.DIRECTORY_SEPARATOR.$path;
    }

    public function boot(): void
    {
        if (is_dir($migrations = $this->modulePath('Database/Migrations'))) {
            $this->loadMigrationsFrom($migrations);
        }

        if (is_file($public = $this->modulePath('Routes/public.php'))) {
            Route::prefix('api')->middleware('api')->group($public);
        }

        if (is_file($protected = $this->modulePath('Routes/api.php'))) {
            Route::prefix('api')
                ->middleware(['api', 'auth:sanctum', 'structure'])
                ->group($protected);
        }

        $this->bootModule();
    }

    /** Point d'extension pour les modules (politiques, observateurs…). */
    protected function bootModule(): void {}
}

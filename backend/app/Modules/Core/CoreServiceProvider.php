<?php

namespace App\Modules\Core;

use App\Modules\Core\Support\Alerts;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\ModuleServiceProvider;

/** Module Core : structures, utilisateurs, rôles, connexion, structure active. */
class CoreServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Une seule instance par requête : la structure active est partagée par tous les modules.
        $this->app->scoped(CurrentStructure::class);
        // Les sources d'alertes sont enregistrées une fois, au démarrage des modules.
        $this->app->singleton(Alerts::class);
    }
}

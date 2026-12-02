<?php

namespace App\Modules\Settings;

use App\Modules\Core\Models\Structure;
use App\Modules\ModuleServiceProvider;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Settings\Services\StructureDefaults;

/** Module Settings : taux, numérotation, alertes et listes de chaque structure. */
class SettingsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SettingsService::class);
    }

    protected function bootModule(): void
    {
        // Chaque nouvelle structure reçoit ses listes de départ.
        Structure::created(fn (Structure $s) => app(StructureDefaults::class)->provision($s));
    }
}

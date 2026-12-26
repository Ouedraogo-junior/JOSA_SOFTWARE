<?php

namespace App\Modules\Platform;

use App\Modules\ModuleServiceProvider;
use App\Modules\Platform\Console\CreateSuperadmin;
use App\Modules\Platform\Console\InstallJosa;
use App\Modules\Platform\Http\Middleware\EnsurePlatformAdmin;

/** Module Platform : espace Superadmin (structures, comptes, accès du support). */
class PlatformServiceProvider extends ModuleServiceProvider
{
    protected function bootModule(): void
    {
        $this->app['router']->aliasMiddleware('platform', EnsurePlatformAdmin::class);
        if ($this->app->runningInConsole()) {
            $this->commands([CreateSuperadmin::class, InstallJosa::class]);
        }
    }
}

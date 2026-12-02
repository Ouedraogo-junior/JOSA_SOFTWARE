<?php

namespace App\Modules\Documents;

use App\Modules\Core\Models\Structure;
use App\Modules\Documents\Services\TemplateDefaults;
use App\Modules\ModuleServiceProvider;

/** Module Documents : modèles de lettres, génération des documents des marchés. */
class DocumentsServiceProvider extends ModuleServiceProvider
{
    protected function bootModule(): void
    {
        Structure::created(fn (Structure $s) => TemplateDefaults::provision($s));
    }
}

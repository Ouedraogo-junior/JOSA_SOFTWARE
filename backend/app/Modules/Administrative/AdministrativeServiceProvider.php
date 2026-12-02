<?php

namespace App\Modules\Administrative;

use App\Modules\Administrative\Models\CompanyAdminPiece;
use App\Modules\Administrative\Services\AdminPieceOverview;
use App\Modules\Core\Support\Alerts;
use App\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Module Administrative : personnel, litiges et pièces administratives de la structure. */
class AdministrativeServiceProvider extends ModuleServiceProvider
{
    protected function bootModule(): void
    {
        // Nom court enregistré dans la dépense créée pour le coût d'une pièce.
        Relation::morphMap(['company_admin_piece' => CompanyAdminPiece::class]);

        $this->app->make(Alerts::class)->register(fn () => app(AdminPieceOverview::class)->alerts());
    }
}

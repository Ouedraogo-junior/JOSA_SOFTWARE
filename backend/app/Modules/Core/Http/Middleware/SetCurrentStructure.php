<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\SupportSession;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Core\Support\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Détermine la structure active à partir de l'en-tête X-Structure-Id.
 * Sans en-tête, la seule structure de l'utilisateur est prise par défaut.
 * Refuse l'accès si l'utilisateur n'est pas rattaché à la structure demandée,
 * sauf au Superadmin pendant un accès du support ouvert (« Entrer dans une structure »).
 */
class SetCurrentStructure
{
    public function __construct(private CurrentStructure $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $structures = $user->structures()->where('structures.active', true)->get();
        // En-tête envoyé par l'interface ; paramètre ?structure= pour les liens ouverts
        // directement (téléchargement d'un fichier dans un nouvel onglet).
        $requested = $request->header('X-Structure-Id') ?? $request->query('structure');

        if ($requested !== null && $requested !== '') {
            $structure = $structures->firstWhere('id', (int) $requested);
            if (! $structure && $user->is_platform_admin) {
                $support = SupportSession::open()->where('user_id', $user->id)->where('structure_id', (int) $requested)->latest('started_at')->first();
                abort_unless($support, 403, "Ouvrez d'abord un accès du support à cette structure (Administration).");
                $this->current->set($support->structure, Role::Admin, true);

                return $next($request);
            }
            abort_unless($structure, 403, "Vous n'avez pas accès à cette structure.");
        } elseif ($structures->count() === 1) {
            $structure = $structures->first();
        } else {
            abort(409, 'Choisissez une structure.');
        }

        /** @var Structure $structure */
        $this->current->set($structure, Role::from($structure->pivot->role));

        return $next($request);
    }
}

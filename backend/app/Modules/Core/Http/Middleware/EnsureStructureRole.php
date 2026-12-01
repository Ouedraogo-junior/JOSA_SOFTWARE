<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\CurrentStructure;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige un rôle dans la structure active.
 * Utilisation : ->middleware('structure.role:admin')
 */
class EnsureStructureRole
{
    public function __construct(private CurrentStructure $current) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(
            $this->current->role() && in_array($this->current->role()->value, $roles, true),
            403,
            "Cette action est réservée à l'administrateur."
        );

        return $next($request);
    }
}

<?php

namespace App\Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Espace d'administration de la plateforme : réservé au Superadmin (FasoDev). */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_platform_admin, 403, "Cet espace est réservé à l'administrateur de la plateforme.");

        return $next($request);
    }
}

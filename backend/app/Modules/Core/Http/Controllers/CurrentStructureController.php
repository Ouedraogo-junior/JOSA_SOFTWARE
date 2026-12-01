<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/** Informations de la structure active et rôle de l'utilisateur. */
class CurrentStructureController extends Controller
{
    public function __invoke(CurrentStructure $current): JsonResponse
    {
        $s = $current->get();

        return response()->json([
            'id' => $s->id,
            'name' => $s->name,
            'acronym' => $s->acronym,
            'role' => $current->role()->value,
            'role_label' => $current->role()->label(),
            'brand_color' => $s->brand_color,
            'accent_color' => $s->accent_color,
            'logo_url' => $s->logoUrl(),
        ]);
    }
}

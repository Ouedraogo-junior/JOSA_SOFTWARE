<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Support\Dashboard;
use App\Modules\Core\Support\Search;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/** Tableau de bord et recherche globale. */
class DashboardController extends Controller
{
    public function index(Request $request, Dashboard $dashboard): JsonResponse
    {
        $data = $request->validate(['period' => ['nullable', Rule::in(array_keys(Dashboard::PERIODS))]]);

        return response()->json($dashboard->build($data['period'] ?? 'annee'));
    }

    public function search(Request $request, Search $search): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        return response()->json(['data' => mb_strlen($q) < 2 ? [] : $search->find($q)]);
    }
}

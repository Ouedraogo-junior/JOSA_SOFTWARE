<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Support\Alerts;
use App\Modules\Core\Support\CurrentStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class AlertController extends Controller
{
    public function index(Alerts $alerts, CurrentStructure $current): JsonResponse
    {
        return response()->json(['data' => $alerts->forCurrentUser($current)]);
    }
}

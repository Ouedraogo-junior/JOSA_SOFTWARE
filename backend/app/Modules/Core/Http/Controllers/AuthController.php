<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Http\Requests\LoginRequest;
use App\Modules\Core\Http\Resources\SessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(LoginRequest $request): SessionResource
    {
        $request->authenticate();
        $request->session()->regenerate();

        return new SessionResource($request->user());
    }

    public function me(Request $request): SessionResource
    {
        return new SessionResource($request->user());
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Déconnecté.']);
    }
}

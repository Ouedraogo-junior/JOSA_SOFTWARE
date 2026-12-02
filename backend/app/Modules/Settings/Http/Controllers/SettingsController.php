<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SettingsController extends Controller
{
    public function __construct(private SettingsService $settings) {}

    public function show(): JsonResponse
    {
        return response()->json($this->settings->all());
    }

    /** Mise à jour partielle : seuls les champs envoyés changent. */
    public function update(Request $request): JsonResponse
    {
        $rules = collect(SettingsService::RULES)->map(fn ($r) => array_merge(['sometimes'], $r))->all();
        $data = $request->validate($rules, [
            'numbering.*.regex' => 'Le préfixe ne contient que des lettres majuscules et des chiffres.',
        ], SettingsService::LABELS);

        return response()->json($this->settings->update($data));
    }
}

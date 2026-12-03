<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Models\Bank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankController extends SimpleListController
{
    protected string $model = Bank::class;

    protected string $table = 'banks';

    /**
     * Ajout « sur place » depuis la demande de caution (maquette : « + Ajouter une autre banque… »),
     * ouvert à tous les membres. Une banque du même nom est réutilisée (et réactivée).
     */
    public function quickAdd(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']], [], ['name' => 'nom de la banque']);
        $name = trim(preg_replace('/\s+/', ' ', $data['name']));

        // Comparaison en PHP : lower() de SQLite ignore les lettres accentuées.
        $key = mb_strtolower($name);
        $bank = Bank::query()->get()->first(fn (Bank $b) => mb_strtolower($b->name) === $key);
        if ($bank) {
            $bank->update(['active' => true]);
        } else {
            $bank = Bank::create(['name' => $name]);
        }

        return response()->json($bank, $bank->wasRecentlyCreated ? 201 : 200);
    }
}

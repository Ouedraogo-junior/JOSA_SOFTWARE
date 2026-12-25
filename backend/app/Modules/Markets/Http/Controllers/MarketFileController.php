<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Services\MarketPresenter;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Pièces jointes d'un marché (le fichier est d'abord envoyé à /files) : pièces scannées de l'offre technique,
 * pièces du dossier de paiement (« label » : clé de la pièce, une seule par pièce).
 */
class MarketFileController extends Controller
{
    public const STEPS = ['technique', 'paiement', 'autre'];

    public function __construct(private CurrentStructure $current) {}

    public function store(Request $request, string $id): JsonResponse
    {
        $market = Market::findOrFail($id);
        $data = $request->validate([
            'file_id' => ['required', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
            'step' => ['required', Rule::in(self::STEPS)],
            'label' => $request->input('step') === 'paiement'
                ? ['required', Rule::in(array_keys(MarketSteps::PAYMENT_PIECES))]
                : ['nullable', 'string', 'max:255'],
        ], [], ['file_id' => 'fichier', 'label' => 'libellé']);

        // Dossier de paiement : un nouveau fichier remplace le précédent pour la même pièce.
        if ($data['step'] === 'paiement') {
            $market->files()->where('step', 'paiement')->where('label', $data['label'])->get()
                ->each(function ($old) {
                    $stored = StoredFile::find($old->file_id);
                    $old->delete();
                    $stored?->delete();
                });
        }
        $market->files()->create($data);

        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)), 201);
    }

    public function destroy(string $id, string $file): JsonResponse
    {
        $market = Market::findOrFail($id);
        $attachment = $market->files()->findOrFail($file);
        $stored = StoredFile::find($attachment->file_id);
        $attachment->delete();
        $stored?->delete();

        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)));
    }
}

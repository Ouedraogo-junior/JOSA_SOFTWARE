<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Services\MarketPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/** Pièces administratives fournies à l'autorité après la soumission (rappel tant qu'il en manque). */
class MarketAdminPieceController extends Controller
{
    public function update(Request $request, string $id, CurrentStructure $current): JsonResponse
    {
        $market = Market::findOrFail($id);
        $data = $request->validate([
            'pieces_deadline' => ['nullable', 'date'],
            'pieces' => ['present', 'array'],
            'pieces.*.admin_piece_type_id' => ['required', Rule::exists('admin_piece_types', 'id')->where('structure_id', $current->id())],
            'pieces.*.provided_at' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['pieces.*.provided_at.before_or_equal' => 'La date de remise ne peut pas être dans le futur.'], [
            'pieces_deadline' => 'délai des pièces', 'pieces.*.provided_at' => 'date de remise',
        ]);

        if ($request->has('pieces_deadline')) {
            $market->update(['pieces_deadline' => $data['pieces_deadline']]);
        }
        foreach ($data['pieces'] as $row) {
            $market->adminPieces()->updateOrCreate(
                ['admin_piece_type_id' => $row['admin_piece_type_id']],
                ['provided_at' => $row['provided_at'] ?? null],
            );
        }

        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)));
    }
}

<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Catalog\Models\Competitor;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Services\MarketPresenter;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Tableau des soumissionnaires d'un lot (ouverture des plis).
 * Les concurrents saisis par leur nom rejoignent la liste des concurrents : leur historique sert aux marchés suivants.
 */
class MarketBidController extends Controller
{
    public function update(Request $request, string $id, string $lot): JsonResponse
    {
        $market = Market::findOrFail($id);
        $lot = $market->lots()->findOrFail($lot);
        abort_unless(MarketSteps::accessible($market, 'soumission'), 409, "Terminez d'abord les offres financière et technique.");

        $data = $request->validate([
            'self' => ['required', 'array'],
            'self.amount_read' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'self.amount_corrected' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'self.observations' => ['nullable', 'string', 'max:500'],
            'bids' => ['present', 'array', 'max:100'],
            'bids.*.name' => ['required', 'string', 'max:255'],
            'bids.*.amount_read' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'bids.*.amount_corrected' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'bids.*.observations' => ['nullable', 'string', 'max:500'],
        ], ['bids.*.name.required' => "Le nom de l'entreprise de la ligne :position est obligatoire."], [
            'bids.*.amount_read' => 'montant lu', 'bids.*.amount_corrected' => 'montant corrigé',
        ]);

        DB::transaction(function () use ($market, $lot, $data) {
            $market->bids()->where('market_lot_id', $lot->id)->delete();

            $market->bids()->create(['market_lot_id' => $lot->id, 'is_self' => true, 'position' => 0] + $this->amounts($data['self']));

            foreach (array_values($data['bids']) as $i => $row) {
                $market->bids()->create([
                    'market_lot_id' => $lot->id,
                    'competitor_id' => $this->competitor($row['name'])->id,
                    'position' => $i + 1,
                ] + $this->amounts($row));
            }
        });

        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)));
    }

    private function amounts(array $row): array
    {
        return [
            'amount_read' => $row['amount_read'] ?? null,
            'amount_corrected' => $row['amount_corrected'] ?? null,
            'observations' => $row['observations'] ?? null,
        ];
    }

    /** Concurrent retrouvé par son nom (sans tenir compte des majuscules), sinon créé. */
    private function competitor(string $name): Competitor
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        // Comparaison en PHP : lower() de SQLite ignore les lettres accentuées (« É »).
        $key = mb_strtolower($name);
        $found = Competitor::query()->get(['id', 'name', 'active'])->first(fn (Competitor $c) => mb_strtolower($c->name) === $key);

        if ($found) {
            $found->active || $found->update(['active' => true]);

            return $found;
        }

        return Competitor::create(['name' => $name]);
    }
}

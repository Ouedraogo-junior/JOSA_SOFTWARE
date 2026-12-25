<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketLot;
use App\Modules\Markets\Services\MarketPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lots et articles (étape 3). Un lot s'enregistre en entier : intitulé + lignes dans l'ordre.
 * Les spécifications demandées / proposées (étape 4) passent par le même enregistrement.
 */
class MarketLotController extends Controller
{
    public function __construct(private CurrentStructure $current) {}

    public function store(Request $request, string $id): JsonResponse
    {
        $market = Market::findOrFail($id);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:500']], [], ['name' => 'intitulé du lot']);
        $position = (int) $market->lots()->max('position') + 1;

        // Le « Lot unique » devient « Lot 1 » dès qu'un second lot est ajouté.
        $market->lots()->where('name', 'Lot unique')->update(['name' => 'Lot 1']);
        $market->lots()->create(['position' => $position, 'name' => $data['name'] ?? "Lot {$position}"]);

        return $this->detail($market);
    }

    public function update(Request $request, string $id, string $lot): JsonResponse
    {
        $market = Market::findOrFail($id);
        /** @var MarketLot $lot */
        $lot = $market->lots()->findOrFail($lot);
        $sid = $this->current->id();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:500'],
            'items' => ['present', 'array', 'max:1000'],
            'items.*.id' => ['nullable', 'integer', Rule::in($lot->items()->pluck('id')->all())],
            'items.*.product_id' => ['nullable', Rule::exists('products', 'id')->where('structure_id', $sid)],
            'items.*.designation' => ['required', 'string', 'max:500'],
            'items.*.origin' => ['nullable', 'string', 'max:255'],
            'items.*.unit' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'items.*.delivery_time' => ['nullable', 'string', 'max:150'],
            'items.*.delivery_earliest' => ['nullable', 'string', 'max:150'],
            'items.*.delivery_latest' => ['nullable', 'string', 'max:150'],
            'items.*.delivery_place' => ['nullable', 'string', 'max:255'],
            'items.*.requested_spec' => ['nullable', 'string', 'max:5000'],
            'items.*.proposed_spec' => ['nullable', 'string', 'max:5000'],
        ], [
            'items.*.designation.required' => 'La désignation de la ligne :position est obligatoire.',
            'items.*.quantity.required' => 'La quantité de la ligne :position est obligatoire.',
            'items.*.unit_price.required' => 'Le prix unitaire de la ligne :position est obligatoire.',
        ], [
            'name' => 'intitulé du lot',
            'items.*.designation' => 'désignation', 'items.*.quantity' => 'quantité', 'items.*.unit_price' => 'prix unitaire',
        ]);

        DB::transaction(function () use ($lot, $data) {
            $lot->update(['name' => $data['name']]);
            $keep = [];
            foreach (array_values($data['items']) as $i => $row) {
                $attributes = collect($row)->except('id')->all() + ['position' => $i + 1];
                $item = ! empty($row['id']) ? $lot->items()->find($row['id']) : null;
                $item ? $item->update($attributes) : $item = $lot->items()->create($attributes);
                $keep[] = $item->id;
            }
            $lot->items()->whereNotIn('id', $keep)->delete();
        });

        return $this->detail($market);
    }

    public function destroy(string $id, string $lot): JsonResponse
    {
        $market = Market::findOrFail($id);
        abort_if($market->lots()->count() <= 1, 409, 'Un marché garde au moins un lot.');
        $market->lots()->findOrFail($lot)->delete();

        return $this->detail($market);
    }

    private function detail(Market $market): JsonResponse
    {
        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)));
    }
}

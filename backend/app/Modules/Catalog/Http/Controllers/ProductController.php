<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductController extends ResourceController
{
    /** Catégories proposées dans le formulaire (saisie libre possible). */
    public const CATEGORIES = [
        'Équipement médical', 'Instrument médical', 'Mobilier médical', 'Consommable médico-chirurgical',
        'Produit chimique', "Produit d'hygiène", 'Mobilier et matériel de bureau', 'Alimentaire', 'Autre',
    ];

    protected string $model = Product::class;

    protected array $searchable = ['designation', 'brand', 'category', 'usual_supplier'];

    protected string $orderBy = 'designation';

    /** Filtre par catégorie (puces du catalogue). */
    protected function query(Request $request): Builder
    {
        return parent::query($request)
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c));
    }

    /**
     * Puces du catalogue : catégories réellement utilisées, avec leur nombre de produits.
     * « suggested » : liste de départ proposée dans le formulaire.
     */
    public function categories(): JsonResponse
    {
        $used = Product::query()->whereNotNull('category')->where('category', '!=', '')
            ->selectRaw('category, count(*) as products')->groupBy('category')->orderBy('category')->get();

        return response()->json([
            'used' => $used->map(fn ($c) => ['name' => $c->category, 'products' => (int) $c->products])->values(),
            'suggested' => self::CATEGORIES,
        ]);
    }

    /**
     * Import d'un tableau d'articles : chaque désignation est rapprochée d'un produit du catalogue au même nom
     * (sans tenir compte des majuscules, accents ni espaces). Avec « create », les produits absents sont ajoutés.
     * La réponse suit l'ordre des lignes reçues.
     */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'create' => ['boolean'],
            'items' => ['required', 'array', 'max:1000'],
            'items.*.designation' => ['required', 'string', 'max:500'],
            'items.*.unit' => ['nullable', 'string', 'max:120'],
            'items.*.origin_country' => ['nullable', 'string', 'max:80'],
            'items.*.reference_price' => ['nullable', 'integer', 'min:0'],
            'items.*.proposed_spec' => ['nullable', 'string', 'max:5000'],
        ]);

        $key = fn (string $s) => Str::of(Str::ascii($s))->lower()->squish()->toString();
        $known = Product::query()->get(['id', 'designation', 'packaging', 'unit', 'origin_country', 'reference_price', 'proposed_spec'])
            ->keyBy(fn ($p) => $key($p->designation));
        $created = 0;

        $result = DB::transaction(function () use ($data, $key, $known, &$created) {
            return collect($data['items'])->map(function ($item) use ($data, $key, $known, &$created) {
                $k = $key($item['designation']);
                $product = $known->get($k);
                if (! $product && ($data['create'] ?? false)) {
                    $product = Product::create([
                        'designation' => Str::limit(Str::squish($item['designation']), 252, '…'),
                        'packaging' => isset($item['unit']) ? Str::limit($item['unit'], 120, '') : null,
                        'origin_country' => $item['origin_country'] ?? null,
                        'reference_price' => $item['reference_price'] ?? null,
                        'proposed_spec' => $item['proposed_spec'] ?? null,
                        'active' => true,
                    ]);
                    $known->put($k, $product);
                    $created++;
                }

                return $product ? [
                    'product_id' => $product->id,
                    'unit' => $product->packaging ?: $product->unit,
                    'origin' => $product->origin_country,
                    'reference_price' => $product->reference_price,
                    'proposed_spec' => $product->proposed_spec,
                ] : null;
            })->all();
        });

        return response()->json(['items' => $result, 'created' => $created]);
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'designation' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'unit' => ['nullable', 'string', 'max:60'],
            'packaging' => ['nullable', 'string', 'max:120'],
            'origin_country' => ['nullable', 'string', 'max:80'],
            'reference_price' => ['nullable', 'integer', 'min:0'],
            'proposed_spec' => ['nullable', 'string', 'max:5000'],
            'usual_supplier' => ['nullable', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function attributes(): array
    {
        return [
            'brand' => 'marque', 'category' => 'catégorie', 'unit' => 'unité', 'packaging' => 'conditionnement',
            'origin_country' => "pays d'origine", 'reference_price' => 'prix de référence',
            'proposed_spec' => 'spécifications proposées', 'usual_supplier' => 'fournisseur habituel',
        ];
    }
}

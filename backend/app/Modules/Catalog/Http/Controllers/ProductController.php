<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ProductController extends ResourceController
{
    /** Catégories proposées dans le formulaire (saisie libre possible). */
    public const CATEGORIES = [
        'Équipement médical', 'Instrument médical', 'Mobilier médical', 'Consommable médico-chirurgical',
        'Produit chimique', "Produit d'hygiène", 'Mobilier et matériel de bureau', 'Alimentaire', 'Autre',
    ];

    protected string $model = Product::class;

    protected array $searchable = ['designation', 'category', 'usual_supplier'];

    protected string $orderBy = 'designation';

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'designation' => ['required', 'string', 'max:255'],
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
            'category' => 'catégorie', 'unit' => 'unité', 'packaging' => 'conditionnement',
            'origin_country' => "pays d'origine", 'reference_price' => 'prix de référence',
            'proposed_spec' => 'spécifications proposées', 'usual_supplier' => 'fournisseur habituel',
        ];
    }
}

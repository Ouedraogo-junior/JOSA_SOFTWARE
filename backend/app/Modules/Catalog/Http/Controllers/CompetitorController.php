<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Models\Competitor;
use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class CompetitorController extends ResourceController
{
    protected string $model = Competitor::class;

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => ['required', 'string', 'max:255', $this->uniqueInStructure('competitors', 'name', $item)],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}

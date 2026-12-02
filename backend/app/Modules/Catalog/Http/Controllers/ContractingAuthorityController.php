<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ContractingAuthorityController extends ResourceController
{
    protected string $model = ContractingAuthority::class;

    protected array $searchable = ['name', 'acronym', 'city'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'acronym' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:80'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}

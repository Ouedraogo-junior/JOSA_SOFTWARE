<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Liste simple (nom + actif), modifiable par l'administrateur, lisible par tous. */
abstract class SimpleListController extends ResourceController
{
    protected bool $adminOnlyWrite = true;

    protected string $table;

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'name' => ['required', 'string', 'max:150', $this->uniqueInStructure($this->table, 'name', $item)],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}

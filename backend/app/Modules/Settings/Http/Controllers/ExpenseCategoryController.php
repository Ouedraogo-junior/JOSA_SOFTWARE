<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Catégories de dépenses : celles des dépenses automatiques se renomment mais restent actives. */
class ExpenseCategoryController extends SimpleListController
{
    protected string $model = ExpenseCategory::class;

    protected string $table = 'expense_categories';

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        if ($item?->is_system) {
            $data['active'] = true;
        }

        return $data;
    }

    protected function beforeDestroy(Model $item): void
    {
        abort_if($item->is_system, 422, 'Cette catégorie est utilisée par les dépenses automatiques : elle peut être renommée, pas supprimée.');
    }
}

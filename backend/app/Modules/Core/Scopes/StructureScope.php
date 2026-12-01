<?php

namespace App\Modules\Core\Scopes;

use App\Modules\Core\Support\CurrentStructure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Limite toutes les requêtes à la structure active. */
class StructureScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $current = app(CurrentStructure::class);

        if ($current->has()) {
            $builder->where($model->qualifyColumn('structure_id'), $current->id());
        }
    }
}

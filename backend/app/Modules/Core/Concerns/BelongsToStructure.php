<?php

namespace App\Modules\Core\Concerns;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Scopes\StructureScope;
use App\Modules\Core\Support\CurrentStructure;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * À utiliser sur tous les modèles métier (marchés, dépenses, produits…).
 * - filtre automatiquement sur la structure active ;
 * - remplit structure_id à la création ;
 * - empêche de déplacer un enregistrement vers une autre structure.
 */
trait BelongsToStructure
{
    public static function bootBelongsToStructure(): void
    {
        static::addGlobalScope(new StructureScope);

        static::creating(function ($model) {
            $current = app(CurrentStructure::class);

            if (! $model->structure_id && $current->has()) {
                $model->structure_id = $current->id();
            }

            if (! $model->structure_id) {
                throw new \LogicException('Impossible de créer '.class_basename($model).' sans structure active.');
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('structure_id')) {
                throw new \LogicException('Un enregistrement ne peut pas changer de structure.');
            }
        });
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(Structure::class);
    }
}

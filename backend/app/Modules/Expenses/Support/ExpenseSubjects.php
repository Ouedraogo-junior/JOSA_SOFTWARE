<?php

namespace App\Modules\Expenses\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Ce à quoi une dépense peut être rattachée (« Marché concerné »).
 *
 * Les modules Marchés publics et Marchés privés s'enregistrent ici :
 * le module Dépenses n'a pas à les connaître. Sans rattachement, la dépense
 * est comptée en frais généraux.
 */
class ExpenseSubjects
{
    /** @var array<string, array{model: class-string<Model>, label: callable(Model): string, options: callable(): iterable<Model>}> */
    private array $types = [];

    /**
     * @param  class-string<Model>  $model
     * @param  callable(Model): string  $label  libellé affiché (« CHR-DR — Fourniture de… »)
     * @param  callable(): iterable<Model>  $options  éléments proposés dans le formulaire
     */
    public function register(string $alias, string $model, callable $label, callable $options): void
    {
        $this->types[$alias] = compact('model', 'label', 'options');
        Relation::morphMap([$alias => $model]);
    }

    public function aliases(): array
    {
        return array_keys($this->types);
    }

    public function label(?Model $subject): ?string
    {
        if (! $subject) {
            return null;
        }
        $alias = $subject->getMorphClass();

        return isset($this->types[$alias]) ? ($this->types[$alias]['label'])($subject) : null;
    }

    /** Choix du formulaire : [{type, id, label}]. */
    public function options(): array
    {
        $out = [];
        foreach ($this->types as $alias => $type) {
            foreach (($type['options'])() as $model) {
                $out[] = ['type' => $alias, 'id' => $model->getKey(), 'label' => ($type['label'])($model)];
            }
        }

        return $out;
    }

    /** Trouve l'élément dans la structure active (les modèles portent BelongsToStructure). */
    public function find(string $alias, int|string $id): ?Model
    {
        $model = $this->types[$alias]['model'] ?? null;

        return $model ? $model::query()->find($id) : null;
    }
}

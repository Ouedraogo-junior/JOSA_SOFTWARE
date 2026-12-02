<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Modules\Core\Http\Controllers\ResourceController;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Support\DocumentCatalog;
use App\Modules\Documents\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Bibliothèque de modèles de lettres. Tout membre peut enregistrer une lettre comme nouveau modèle
 * (cahier des charges, étape 3) ; modifier ou supprimer un modèle existant revient à l'administrateur.
 */
class DocumentTemplateController extends ResourceController
{
    protected string $model = DocumentTemplate::class;

    protected array $with = ['procedureType:id,name'];

    protected function query(Request $request): Builder
    {
        return parent::query($request)->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->reorder()->orderBy('type')->orderByDesc('is_default')->orderBy('name');
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'type' => [$item ? 'prohibited' : 'required', Rule::in(array_keys(DocumentCatalog::LETTERS))],
            'name' => ['required', 'string', 'max:255'],
            'procedure_type_id' => ['nullable', Rule::exists('procedure_types', 'id')->where('structure_id', $this->current->id())],
            'body' => ['required', 'string', 'max:200000'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    protected function attributes(): array
    {
        return ['type' => 'type de document', 'name' => 'nom du modèle', 'procedure_type_id' => 'type de procédure', 'body' => 'texte du modèle'];
    }

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        $data['body'] = HtmlSanitizer::clean($data['body']);
        if (! $this->current->isAdmin()) {
            unset($data['is_default']);
        }

        return $data;
    }

    protected function saved(Model $item, array $data, Request $request): void
    {
        // Un seul modèle par défaut pour un type de document.
        if ($item->is_default) {
            DocumentTemplate::where('type', $item->type)->where('id', '!=', $item->id)->update(['is_default' => false]);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur modifie un modèle existant.");

        return parent::update($request, $id);
    }

    protected function beforeDestroy(Model $item): void
    {
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur supprime un modèle.");
        abort_if(DocumentTemplate::where('type', $item->type)->count() <= 1, 409, 'Gardez au moins un modèle pour ce document.');
        DB::table('market_documents')->where('document_template_id', $item->id)->update(['document_template_id' => null]);
    }

    /** Types de lettres et champs proposés dans l'éditeur. */
    public function catalog(): JsonResponse
    {
        return response()->json([
            'types' => collect(DocumentCatalog::LETTERS)->map(fn ($label, $key) => compact('key', 'label'))->values(),
            'fields' => collect(DocumentCatalog::FIELDS)->map(fn ($fields, $group) => [
                'group' => $group,
                'fields' => collect($fields)->map(fn ($label, $key) => compact('key', 'label'))->values(),
            ])->values(),
        ]);
    }

    protected function transform(Model $item): array
    {
        return $item->toArray() + ['type_label' => DocumentCatalog::LETTERS[$item->type] ?? $item->type, 'can_edit' => $this->current->isAdmin()];
    }
}

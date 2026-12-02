<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Contrôleur générique pour les listes simples d'une structure
 * (produits, banques, autorités, personnel…).
 *
 * Les modèles utilisés doivent porter le trait BelongsToStructure : la recherche
 * d'un enregistrement par son id ne trouve donc jamais celui d'une autre structure.
 */
abstract class ResourceController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    /** Colonnes parcourues par la recherche (?q=). */
    protected array $searchable = ['name'];

    protected string $orderBy = 'name';

    protected string $orderDirection = 'asc';

    /** Relations chargées avec chaque enregistrement. */
    protected array $with = [];

    /** Écriture réservée à l'administrateur de la structure (lecture ouverte à tous). */
    protected bool $adminOnlyWrite = false;

    public function __construct(protected CurrentStructure $current) {}

    /** Règles de validation ; $item est null à la création. */
    abstract protected function rules(Request $request, ?Model $item): array;

    /** Messages d'erreur propres à ce formulaire. */
    protected function messages(): array
    {
        return [];
    }

    /** Noms des champs dans les messages d'erreur. */
    protected function attributes(): array
    {
        return [];
    }

    /** Point d'extension : ajuster les données validées avant enregistrement. */
    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        return $data;
    }

    /** Point d'extension : après création ou modification (dépense liée, historique…). */
    protected function saved(Model $item, array $data, Request $request): void {}

    /** Point d'extension : vérifier qu'une suppression est permise. */
    protected function beforeDestroy(Model $item): void {}

    /** Représentation JSON d'un enregistrement. */
    protected function transform(Model $item): array
    {
        return $item->toArray();
    }

    protected function query(Request $request): Builder
    {
        $query = $this->model::query()->with($this->with);

        if ($q = trim((string) $request->query('q'))) {
            $query->where(function (Builder $w) use ($q) {
                foreach ($this->searchable as $column) {
                    $w->orWhere($column, 'like', '%'.$q.'%');
                }
            });
        }

        if ($request->boolean('active_only')) {
            $query->where('active', true);
        }

        return $query->orderBy($this->orderBy, $this->orderDirection)->orderBy('id');
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 50), 1), 500);
        $page = $this->query($request)->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn ($i) => $this->transform($i))->values(),
            'meta' => [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'can_write' => $this->canWrite(),
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->transform($this->find($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeWrite();
        $data = $request->validate($this->rules($request, null), $this->messages(), $this->attributes());
        $item = $this->model::create($this->prepare($data, $request, null));
        $this->saved($item, $data, $request);

        return response()->json($this->transform($item->fresh($this->with)), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->authorizeWrite();
        $item = $this->find($id);
        $data = $request->validate($this->rules($request, $item), $this->messages(), $this->attributes());
        $item->update($this->prepare($data, $request, $item));
        $this->saved($item, $data, $request);

        return response()->json($this->transform($item->fresh($this->with)));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->authorizeWrite();
        $item = $this->find($id);
        $this->beforeDestroy($item);

        try {
            $item->delete();
        } catch (QueryException) {
            abort(409, 'Cet élément est utilisé ailleurs : désactivez-le plutôt que de le supprimer.');
        }

        return response()->json(['message' => 'Supprimé.']);
    }

    /** Règle d'unicité limitée à la structure active (deux structures peuvent avoir la même banque). */
    protected function uniqueInStructure(string $table, string $column, ?Model $item = null): Unique
    {
        return Rule::unique($table, $column)
            ->where('structure_id', $this->current->id())
            ->ignore($item?->getKey());
    }

    protected function find(string $id): Model
    {
        return $this->model::query()->with($this->with)->findOrFail($id);
    }

    protected function canWrite(): bool
    {
        return ! $this->adminOnlyWrite || $this->current->isAdmin();
    }

    protected function authorizeWrite(): void
    {
        abort_unless($this->canWrite(), 403, "Cette action est réservée à l'administrateur.");
    }
}

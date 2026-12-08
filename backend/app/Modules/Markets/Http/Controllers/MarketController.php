<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Http\Controllers\ResourceController;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Services\MarketPresenter;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Marchés publics : liste, fiche (création, modification), suppression par l'administrateur. */
class MarketController extends ResourceController
{
    protected string $model = Market::class;

    protected array $searchable = ['title', 'notice_reference'];

    protected string $orderBy = 'id';

    protected string $orderDirection = 'desc';

    protected array $with = MarketPresenter::LIST_WITH;

    private bool $detailed = false;

    protected function query(Request $request): Builder
    {
        $query = $this->model::query()->with($this->with);

        if ($q = trim((string) $request->query('q'))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $query->where(fn (Builder $w) => $w->where('title', 'like', $like)
                ->orWhere('notice_reference', 'like', $like)
                ->orWhereHas('authority', fn (Builder $a) => $a->where('name', 'like', $like)->orWhere('acronym', 'like', $like)));
        }
        if ($status = $request->query('status')) {
            $query->whereIn('status', explode(',', $status));
        }
        // Période : d'après la date limite de dépôt (ou la création, pour un marché sans date).
        if ($from = $request->query('from')) {
            $query->whereRaw('date(coalesce(deposit_deadline, created_at)) >= ?', [$from]);
        }
        if ($to = $request->query('to')) {
            $query->whereRaw('date(coalesce(deposit_deadline, created_at)) <= ?', [$to]);
        }

        return $query->orderByDesc('id');
    }

    protected function rules(Request $request, ?Model $item): array
    {
        $sid = $this->current->id();

        return [
            'title' => ['required', 'string', 'max:500'],
            'procedure_type_id' => ['nullable', Rule::exists('procedure_types', 'id')->where('structure_id', $sid)],
            'contracting_authority_id' => ['required', Rule::exists('contracting_authorities', 'id')->where('structure_id', $sid)],
            'notice_reference' => ['nullable', 'string', 'max:255'],
            'notice_date' => ['nullable', 'date'],
            'review' => ['nullable', 'string', 'max:255'],
            'funding_source' => ['nullable', 'string', 'max:255'],
            'file_price' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'budget' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'bond_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'execution_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'deposit_deadline' => ['nullable', 'date'],
            'amounts_mode' => ['required', Rule::in(['HTVA', 'TTC'])],
            'lots_count' => $item ? ['prohibited'] : ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    protected function attributes(): array
    {
        return [
            'title' => 'intitulé', 'procedure_type_id' => 'type de procédure', 'contracting_authority_id' => 'autorité contractante',
            'notice_reference' => "référence de l'avis", 'notice_date' => "date de l'avis", 'review' => 'revue des marchés publics',
            'funding_source' => 'source de financement', 'file_price' => 'prix du dossier', 'budget' => 'budget prévisionnel',
            'bond_amount' => 'montant de la caution', 'execution_days' => "délai d'exécution", 'deposit_deadline' => 'date limite de dépôt',
            'amounts_mode' => 'montants exprimés en', 'lots_count' => 'nombre de lots',
        ];
    }

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        unset($data['lots_count']);
        if (! $item) {
            $data += [
                'created_by' => Auth::id(),
                'completed_steps' => [],
                'current_step' => 'achat',
                'status' => 'preparation',
                'technical_pieces' => array_keys(MarketSteps::TECHNICAL_PIECES),
            ];
        }

        return $data;
    }

    protected function saved(Model $item, array $data, Request $request): void
    {
        /** @var Market $item */
        if ($item->wasRecentlyCreated) {
            $n = max(1, (int) ($data['lots_count'] ?? 1));
            for ($i = 1; $i <= $n; $i++) {
                $item->lots()->create(['position' => $i, 'name' => $n === 1 ? 'Lot unique' : "Lot {$i}"]);
            }
        }
    }

    public function show(string $id): JsonResponse
    {
        $this->detailed = true;

        return parent::show($id);
    }

    public function store(Request $request): JsonResponse
    {
        $this->detailed = true;
        $this->with = MarketPresenter::DETAIL_WITH;

        return parent::store($request);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->detailed = true;
        $this->with = MarketPresenter::DETAIL_WITH;

        return parent::update($request, $id);
    }

    protected function find(string $id): Model
    {
        return $this->model::query()->with($this->detailed ? MarketPresenter::DETAIL_WITH : $this->with)->findOrFail($id);
    }

    /** Nombre de marchés par statut (puces de la liste). */
    public function statuses(): JsonResponse
    {
        $counts = Market::query()->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');

        return response()->json(collect(MarketSteps::STATUSES)
            ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => (int) ($counts[$key] ?? 0)])
            ->values());
    }

    /**
     * Suppression par l'administrateur, si aucune dépense du marché n'a été validée ou payée.
     * Les demandes automatiques en attente partent avec lui ; les autres passent en frais généraux.
     */
    protected function beforeDestroy(Model $item): void
    {
        /** @var Market $item */
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur peut supprimer un marché.");
        abort_if($item->expenses()->whereIn('status', [Expense::APPROVED, Expense::PAID])->exists(), 409,
            'Ce marché a des dépenses validées ou payées : il ne peut pas être supprimé.');

        // Fichiers propres au marché, effacés après lui (reçu d'achat, pièces de la caution, scans).
        $bond = $item->bond;
        $this->filesToDelete = array_values(array_filter([
            $item->purchase_file_id, ...$item->files->pluck('file_id'),
            $bond?->file_id, $bond?->specs_file_id, $bond?->template_file_id, $bond?->notice_file_id,
        ]));

        app(ExpenseRecorder::class)->detach($item);
        $bond?->delete();
        $item->expenses()->update(['subject_type' => null, 'subject_id' => null]);
    }

    /** @var array<int> */
    private array $filesToDelete = [];

    public function destroy(string $id): JsonResponse
    {
        $response = parent::destroy($id);
        StoredFile::whereIn('id', $this->filesToDelete)->get()->each->delete();

        return $response;
    }

    protected function transform(Model $item): array
    {
        $presenter = app(MarketPresenter::class);

        /** @var Market $item */
        return $this->detailed ? $presenter->detail($item) : $presenter->summary($item);
    }
}

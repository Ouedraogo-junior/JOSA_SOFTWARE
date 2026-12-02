<?php

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Core\Http\Controllers\ResourceController;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Support\ExpenseSubjects;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Dépenses : tout membre de la structure fait une demande ; seul l'administrateur
 * l'approuve, la rejette ou enregistre son paiement.
 */
class ExpenseController extends ResourceController
{
    protected string $model = Expense::class;

    protected array $searchable = ['label', 'beneficiary'];

    protected string $orderBy = 'spent_on';

    protected string $orderDirection = 'desc';

    protected array $with = ['category:id,name,code', 'requester:id,name', 'validator:id,name', 'payer:id,name', 'file', 'paymentFile', 'subject'];

    protected function query(Request $request): Builder
    {
        $query = parent::query($request)->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->whereIn('status', explode(',', $status));
        }
        if ($category = $request->query('category')) {
            $query->where('expense_category_id', $category);
        }
        if ($request->boolean('mine')) {
            $query->where('requested_by', Auth::id());
        }
        if ($subject = $request->query('subject')) {
            // « general » : frais généraux ; sinon « type:id ».
            $subject === 'general'
                ? $query->whereNull('subject_type')
                : $query->where('subject_type', strtok($subject, ':'))->where('subject_id', strtok(':'));
        }
        if ($from = $request->query('from')) {
            $query->whereDate('spent_on', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->whereDate('spent_on', '<=', $to);
        }

        return $query;
    }

    protected function rules(Request $request, ?Model $item): array
    {
        $sid = $this->current->id();
        $subjects = app(ExpenseSubjects::class);

        return [
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('structure_id', $sid)],
            'label' => ['required', 'string', 'max:255'],
            'beneficiary' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $sid)],
            'subject_type' => ['nullable', Rule::in($subjects->aliases())],
            'subject_id' => ['nullable', 'required_with:subject_type', 'integer',
                function ($attribute, $value, $fail) use ($request, $subjects) {
                    $type = $request->input('subject_type');
                    if ($type && $value && ! $subjects->find($type, $value)) {
                        $fail('Ce marché est introuvable.');
                    }
                }],
        ];
    }

    protected function attributes(): array
    {
        return [
            'expense_category_id' => 'catégorie', 'label' => 'objet', 'beneficiary' => 'bénéficiaire',
            'amount' => 'montant', 'spent_on' => 'date', 'file_id' => 'justificatif',
            'subject_type' => 'marché concerné', 'subject_id' => 'marché concerné',
            'paid_on' => 'date du paiement', 'payment_method' => 'mode de paiement',
            'payment_reference' => 'référence du paiement', 'payment_file_id' => 'preuve de paiement',
            'reason' => 'motif du rejet',
        ];
    }

    protected function messages(): array
    {
        return [
            'spent_on.before_or_equal' => 'La date ne peut pas être dans le futur.',
            'amount.min' => 'Le montant doit être supérieur à zéro.',
        ];
    }

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        $data['subject_type'] ??= null;
        $data['subject_id'] = $data['subject_type'] ? ($data['subject_id'] ?? null) : null;

        if (! $item) {
            $data['status'] = Expense::PENDING;
            $data['requested_by'] = Auth::id();
        } elseif ($item->status === Expense::REJECTED) {
            // Corrigée après un rejet : la demande repart chez l'administrateur.
            $data['status'] = Expense::PENDING;
            $data['rejection_reason'] = null;
            $data['validated_by'] = null;
            $data['validated_at'] = null;
        }

        return $data;
    }

    public function update(Request $request, string $id): JsonResponse
    {
        /** @var Expense $item */
        $item = $this->find($id);
        abort_unless($this->canEdit($item), 403, $item->status === Expense::PAID
            ? 'Une dépense payée ne se modifie plus.'
            : 'Vous ne pouvez modifier que vos demandes en attente ou rejetées.');

        return parent::update($request, $id);
    }

    protected function beforeDestroy(Model $item): void
    {
        /** @var Expense $item */
        abort_unless($this->canDelete($item), 403, $item->status === Expense::PAID
            ? 'Une dépense payée ne se supprime pas.'
            : 'Vous ne pouvez supprimer que vos demandes en attente ou rejetées.');
    }

    /** L'administrateur approuve une demande en attente. */
    public function approve(string $id): JsonResponse
    {
        $expense = $this->adminFind($id);
        abort_unless($expense->isPending(), 409, 'Seule une demande en attente peut être approuvée.');

        $expense->update(['status' => Expense::APPROVED, 'validated_by' => Auth::id(), 'validated_at' => now(), 'rejection_reason' => null]);

        return response()->json($this->transform($expense->fresh($this->with)));
    }

    /** L'administrateur rejette une demande (en attente ou approuvée non payée), avec un motif. */
    public function reject(Request $request, string $id): JsonResponse
    {
        $expense = $this->adminFind($id);
        abort_unless(in_array($expense->status, [Expense::PENDING, Expense::APPROVED], true), 409,
            'Une dépense payée ou déjà rejetée ne peut pas être rejetée.');
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], $this->attributes());

        $expense->update(['status' => Expense::REJECTED, 'rejection_reason' => $data['reason'], 'validated_by' => Auth::id(), 'validated_at' => now()]);

        return response()->json($this->transform($expense->fresh($this->with)));
    }

    /** Décaissement d'une dépense approuvée, avec la preuve de paiement. */
    public function pay(Request $request, string $id): JsonResponse
    {
        $expense = $this->adminFind($id);
        abort_unless($expense->status === Expense::APPROVED, 409, 'La dépense doit être approuvée avant d’être payée.');
        $data = $request->validate([
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$expense->spent_on->toDateString()],
            'payment_method' => ['required', Rule::in(Expense::PAYMENT_METHODS)],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payment_file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
        ], [
            'paid_on.before_or_equal' => 'La date du paiement ne peut pas être dans le futur.',
            'paid_on.after_or_equal' => 'La date du paiement ne peut pas précéder la date de la dépense.',
        ], $this->attributes());

        $expense->update($data + ['status' => Expense::PAID, 'paid_by' => Auth::id()]);

        return response()->json($this->transform($expense->fresh($this->with)));
    }

    /** Chiffres du haut de la page Dépenses et pastille du menu. */
    public function summary(): JsonResponse
    {
        $byStatus = Expense::query()
            ->select('status', DB::raw('count(*) as n'), DB::raw('coalesce(sum(amount), 0) as total'))
            ->groupBy('status')->get()->keyBy('status');
        $counted = Expense::where('status', '!=', Expense::REJECTED);
        $all = (clone $counted)->count();

        return response()->json([
            'statuses' => collect(Expense::STATUSES)->mapWithKeys(fn ($s) => [$s => [
                'count' => (int) ($byStatus[$s]->n ?? 0), 'amount' => (int) ($byStatus[$s]->total ?? 0),
            ]]),
            'total_count' => (int) $byStatus->sum('n'),
            'last_30_days' => (int) (clone $counted)->whereDate('spent_on', '>=', Carbon::today()->subDays(30))->sum('amount'),
            'linked_percent' => $all ? (int) round((clone $counted)->whereNotNull('subject_type')->count() * 100 / $all) : 0,
            'mine_count' => Expense::where('requested_by', Auth::id())->count(),
        ]);
    }

    /** Choix « Marché concerné » du formulaire. */
    public function subjects(ExpenseSubjects $subjects): JsonResponse
    {
        return response()->json(['data' => $subjects->options()]);
    }

    protected function transform(Model $item): array
    {
        /** @var Expense $item */
        return array_merge($item->toArray(), [
            'subject_label' => app(ExpenseSubjects::class)->label($item->subject),
            'can_edit' => $this->canEdit($item),
            'can_delete' => $this->canDelete($item),
            'is_mine' => $item->requested_by === Auth::id(),
        ]);
    }

    private function canEdit(Expense $e): bool
    {
        if ($e->status === Expense::PAID) {
            return false;
        }
        if ($this->current->isAdmin()) {
            return true;
        }

        return $e->requested_by === Auth::id() && in_array($e->status, [Expense::PENDING, Expense::REJECTED], true);
    }

    private function canDelete(Expense $e): bool
    {
        if ($e->status === Expense::PAID) {
            return false;
        }
        if ($this->current->isAdmin()) {
            return true;
        }

        return ! $e->is_auto && $e->requested_by === Auth::id() && in_array($e->status, [Expense::PENDING, Expense::REJECTED], true);
    }

    private function adminFind(string $id): Expense
    {
        abort_unless($this->current->isAdmin(), 403, 'Seul l’administrateur valide et paie les dépenses.');

        return $this->find($id);
    }
}

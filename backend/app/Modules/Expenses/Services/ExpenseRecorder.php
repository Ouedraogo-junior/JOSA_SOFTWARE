<?php

namespace App\Modules\Expenses\Services;

use App\Modules\Expenses\Models\Expense;
use App\Modules\Settings\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Dépenses créées par le logiciel (achat du dossier, frais de caution, pièces administratives,
 * enregistrement, intérêts bancaires…). Elles suivent le même circuit que les autres :
 * en attente de validation par l'administrateur.
 */
class ExpenseRecorder
{
    /**
     * Crée ou met à jour la dépense liée à $source.
     * Une dépense déjà validée ou payée n'est plus modifiée ; un montant nul retire la demande en attente.
     *
     * @param  array{label: string, amount: int, spent_on: string, beneficiary?: ?string, subject?: ?Model, file_id?: ?int}  $data
     */
    public function syncFor(Model $source, string $categoryCode, array $data): ?Expense
    {
        // Une source peut porter plusieurs dépenses automatiques (achat du dossier, enregistrement…) : une par catégorie.
        $expense = Expense::where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->where('expense_category_id', $this->categoryId($categoryCode))->first();

        if ($expense && ! in_array($expense->status, [Expense::PENDING, Expense::REJECTED], true)) {
            return $expense;
        }

        if (($data['amount'] ?? 0) <= 0) {
            $expense?->delete();

            return null;
        }

        $attributes = [
            'expense_category_id' => $this->categoryId($categoryCode),
            'label' => $data['label'],
            'amount' => $data['amount'],
            'spent_on' => $data['spent_on'],
            'beneficiary' => $data['beneficiary'] ?? null,
            'file_id' => $data['file_id'] ?? null,
            'subject_type' => isset($data['subject']) ? $data['subject']->getMorphClass() : null,
            'subject_id' => isset($data['subject']) ? $data['subject']->getKey() : null,
            'status' => Expense::PENDING,
            'rejection_reason' => null,
        ];

        if ($expense) {
            $expense->update($attributes);

            return $expense;
        }

        return Expense::create($attributes + [
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'is_auto' => true,
            'requested_by' => Auth::id(),
        ]);
    }

    /** Dépense créée et validée d'office (ex. enregistrement validé par l'administrateur). */
    public function recordApproved(Model $source, string $categoryCode, array $data): Expense
    {
        $expense = $this->syncFor($source, $categoryCode, $data);
        $expense->update(['status' => Expense::APPROVED, 'validated_by' => Auth::id(), 'validated_at' => now()]);

        return $expense;
    }

    /** Retire la demande liée si elle n'a pas encore été validée ; sinon la garde dans l'historique. */
    public function detach(Model $source): void
    {
        Expense::where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->get()
            ->each(fn (Expense $e) => in_array($e->status, [Expense::PENDING, Expense::REJECTED], true)
                ? $e->delete()
                : $e->update(['source_type' => null, 'source_id' => null]));
    }

    public function categoryId(string $code): int
    {
        return ExpenseCategory::where('code', $code)->valueOrFail('id');
    }
}

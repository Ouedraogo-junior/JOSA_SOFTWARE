<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Documents\Services\DocumentNumbers;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Services\MarketPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Après attribution : numéro de proforma, validation de l'enregistrement aux impôts. */
class MarketAwardController extends Controller
{
    public function __construct(private CurrentStructure $current, private ExpenseRecorder $recorder) {}

    /** « Générer la facture proforma » : un numéro est attribué une seule fois. */
    public function proforma(string $id, DocumentNumbers $numbers): JsonResponse
    {
        $market = Market::with('lots.items')->findOrFail($id);
        if ($market->wonLots()->isEmpty()) {
            throw ValidationException::withMessages(['lots' => 'Marquez au moins un lot « Retenu » pour établir la proforma.']);
        }
        if (! $market->proforma_number) {
            $market->update(['proforma_number' => $numbers->next('proforma'), 'proforma_date' => now()->toDateString()]);
        }

        return $this->detail($market);
    }

    /** L'administrateur valide l'enregistrement : le total devient une dépense validée du marché. */
    public function validateRegistration(string $id): JsonResponse
    {
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur valide l'enregistrement.");
        $market = Market::with(['lots.items', 'authority'])->findOrFail($id);
        abort_if($market->registration_validated_at, 409, "L'enregistrement est déjà validé.");
        if (! $market->registration_on) {
            throw ValidationException::withMessages(['registration_on' => "Saisissez la date d'enregistrement."]);
        }
        if ($market->wonLots()->isEmpty()) {
            throw ValidationException::withMessages(['registration_on' => 'Aucun lot retenu : rien à enregistrer.']);
        }

        $r = $market->registration();
        $market->update([
            'registration_base' => $r['base'], 'registration_rate' => $r['rate'], 'registration_duty' => $r['duty'],
            'registration_total' => $r['total'], 'registration_validated_at' => now(), 'registration_validated_by' => Auth::id(),
        ]);
        $this->recorder->recordApproved($market, 'enregistrement', [
            'label' => 'Enregistrement du marché '.($market->authority->acronym ?: $market->authority->name).' aux impôts',
            'amount' => $r['total'],
            'spent_on' => $market->registration_on->toDateString(),
            'beneficiary' => 'Direction Générale des Impôts',
            'subject' => $market,
        ]);

        return $this->detail($market);
    }

    /** Annule la validation (correction), tant que la dépense n'est pas payée. */
    public function cancelRegistration(string $id): JsonResponse
    {
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur annule la validation.");
        $market = Market::findOrFail($id);
        abort_if($market->isDone('enregistrement'), 409, "L'étape est terminée : l'enregistrement ne peut plus être modifié.");
        $expense = $market->expenses()->whereHas('category', fn ($q) => $q->where('code', 'enregistrement'))->where('is_auto', true)->first();
        abort_if($expense?->status === Expense::PAID, 409, "La dépense d'enregistrement est déjà payée.");

        $expense?->delete();
        $market->update(['registration_validated_at' => null, 'registration_validated_by' => null, 'registration_rate' => null, 'registration_total' => null]);

        return $this->detail($market);
    }

    private function detail(Market $market): JsonResponse
    {
        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)));
    }
}

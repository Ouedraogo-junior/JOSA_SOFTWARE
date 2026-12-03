<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBond;
use App\Modules\Markets\Services\MarketPresenter;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement d'une étape : PUT /markets/{id}/steps/{étape}.
 * « complete: true » correspond au bouton « Enregistrer et passer à l'étape suivante ».
 */
class MarketStepController extends Controller
{
    public function __construct(private CurrentStructure $current, private ExpenseRecorder $recorder) {}

    public function update(Request $request, string $id, string $step): JsonResponse
    {
        $market = Market::with(MarketPresenter::DETAIL_WITH)->findOrFail($id);
        $def = MarketSteps::get($step);

        abort_unless($def, 404, 'Étape inconnue.');
        abort_if($def['part'] !== null, 409, "Cette étape n'est pas encore disponible.");
        abort_if($def['admin'] && ! $this->current->isAdmin(), 403, "Cette étape est réservée à l'administrateur.");
        abort_unless(MarketSteps::accessible($market, $step), 409, "Terminez d'abord les étapes précédentes.");

        $complete = $request->boolean('complete');

        DB::transaction(function () use ($request, $market, $step, $complete) {
            match ($step) {
                'achat' => $this->purchase($request, $market, $complete),
                'caution' => $this->bond($request, $market, $complete),
                'financiere' => $this->financial($request, $market, $complete),
                'technique' => $this->technical($request, $market, $complete),
                'soumission' => $this->submission($request, $market, $complete),
            };
            if ($complete) {
                $market->complete($step);
            }
            $market->save();
        });

        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)));
    }

    /** Étape 1 : date, montant et reçu ; le prix du dossier devient une dépense à valider. */
    private function purchase(Request $request, Market $market, bool $complete): void
    {
        $data = $request->validate([
            'purchased_on' => [$complete ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
            'purchase_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'purchase_file_id' => [$complete ? 'required' : 'nullable', $this->fileRule()],
        ], [
            'purchase_file_id.required' => "Joignez le justificatif d'achat (reçu scanné ou photo).",
            'purchased_on.before_or_equal' => "La date d'achat ne peut pas être dans le futur.",
        ], ['purchased_on' => "date d'achat", 'purchase_amount' => 'montant payé', 'purchase_file_id' => "justificatif d'achat"]);

        $market->fill($data);

        if ($market->purchased_on) {
            $authority = $market->authority;
            $this->recorder->syncFor($market, 'dossier', [
                'label' => 'Achat du dossier '.($authority->acronym ?: $authority->name),
                'amount' => (int) ($market->purchase_amount ?? 0),
                'spent_on' => $market->purchased_on->toDateString(),
                'beneficiary' => $authority->name,
                'file_id' => $market->purchase_file_id,
                'subject' => $market,
            ]);
        }
    }

    /** Étape 2 : demande de caution, réponse de la banque, caution obtenue ; les frais deviennent une dépense. */
    private function bond(Request $request, Market $market, bool $complete): void
    {
        $sid = $this->current->id();
        $data = $request->validate([
            'bank_id' => [$complete ? 'required' : 'nullable', Rule::exists('banks', 'id')->where('structure_id', $sid)],
            'amount' => [$complete ? 'required' : 'nullable', 'integer', 'min:1', 'max:999999999999'],
            'deposit_deadline' => ['nullable', 'date'],
            'validity' => ['nullable', 'string', 'max:100'],
            'salutation_id' => ['nullable', Rule::exists('salutations', 'id')->where('structure_id', $sid)],
            'status' => ['nullable', Rule::in(MarketBond::STATUSES)],
            'specs_file_id' => ['nullable', $this->fileRule()],
            'template_file_id' => ['nullable', $this->fileRule()],
            'notice_file_id' => ['nullable', $this->fileRule()],
            'file_id' => ['nullable', $this->fileRule()],
            'expires_on' => ['nullable', 'date'],
            'fees' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ], [], [
            'bank_id' => 'banque', 'amount' => 'montant de la caution', 'deposit_deadline' => 'délai de dépôt',
            'validity' => 'délai de validité', 'salutation_id' => "formule d'appel", 'status' => 'réponse de la banque',
            'file_id' => 'caution obtenue', 'expires_on' => "date d'expiration", 'fees' => 'frais de caution',
        ]);

        $data['status'] ??= 'draft';
        // Caution jointe : la banque l'a accordée.
        if (! empty($data['file_id']) && in_array($data['status'], ['draft', 'pending'], true)) {
            $data['status'] = 'granted';
        }
        // « Passer à l'étape suivante » sans réponse : la demande est envoyée, en attente de la banque.
        if ($complete && $data['status'] === 'draft') {
            $data['status'] = 'pending';
        }

        $bond = $market->bond ?? new MarketBond(['market_id' => $market->id, 'kind' => 'soumission']);
        $bond->fill($data)->save();
        $market->setRelation('bond', $bond);

        if (! empty($data['amount'])) {
            $market->bond_amount = $data['amount'];
        }

        $authority = $market->authority;
        $bank = $bond->bank()->value('name');
        $this->recorder->syncFor($bond, 'caution', [
            'label' => 'Frais de caution de soumission '.($authority->acronym ?: $authority->name),
            'amount' => (int) ($bond->fees ?? 0),
            'spent_on' => now()->toDateString(),
            'beneficiary' => $bank,
            'subject' => $market,
        ]);
    }

    /** Étape 3 : les articles sont enregistrés par lot ; ici additifs, rabais et passage à l'étape suivante. */
    private function financial(Request $request, Market $market, bool $complete): void
    {
        $data = $request->validate([
            'additives' => ['nullable', 'string', 'max:255'],
            'discount' => ['nullable', 'string', 'max:255'],
        ], [], ['additives' => 'additifs', 'discount' => 'rabais']);

        $market->fill(array_filter([
            'additives' => $data['additives'] ?? null,
            'discount' => $data['discount'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''));

        if ($complete) {
            $items = $market->lots->flatMap->items;
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Ajoutez au moins un article à un lot.']);
            }
            $incomplete = $items->filter(fn ($i) => $i->quantity <= 0 || $i->unit_price <= 0)->count();
            if ($incomplete) {
                throw ValidationException::withMessages(['items' => $incomplete > 1
                    ? "{$incomplete} articles n'ont pas de quantité ou de prix unitaire."
                    : "Un article n'a pas de quantité ou de prix unitaire."]);
            }
        }
    }

    /** Étape 4 : pièces de l'offre technique cochées ; les pièces scannées passent par /files. */
    private function technical(Request $request, Market $market, bool $complete): void
    {
        $data = $request->validate([
            'technical_pieces' => ['present', 'array'],
            'technical_pieces.*' => ['string', Rule::in(array_keys(MarketSteps::TECHNICAL_PIECES))],
        ], [], ['technical_pieces' => 'pièces à inclure']);

        // Toujours dans l'ordre d'assemblage.
        $market->technical_pieces = array_values(array_intersect(array_keys(MarketSteps::TECHNICAL_PIECES), $data['technical_pieces']));

        if ($complete && ! $market->technical_pieces) {
            throw ValidationException::withMessages(['technical_pieces' => "Cochez au moins une pièce de l'offre technique."]);
        }
    }

    /**
     * Étape 5 : date et heure de dépôt, lieu, accusé de réception, bordereau d'envoi
     * (préparé par la secrétaire et joint), délai pour fournir les pièces administratives.
     * Le tableau des soumissionnaires s'enregistre par lot (/bids) ; il se complète après l'ouverture des plis.
     */
    private function submission(Request $request, Market $market, bool $complete): void
    {
        $data = $request->validate([
            'submitted_at' => [$complete ? 'required' : 'nullable', 'date'],
            'submission_place' => ['nullable', 'string', 'max:255'],
            'receipt_file_id' => ['nullable', $this->fileRule()],
            'dispatch_file_id' => ['nullable', $this->fileRule()],
            'pieces_deadline' => ['nullable', 'date'],
        ], ['submitted_at.required' => "Indiquez la date et l'heure de dépôt de l'offre."], [
            'submitted_at' => 'date de dépôt', 'submission_place' => 'lieu de dépôt', 'receipt_file_id' => 'accusé de réception',
            'dispatch_file_id' => "bordereau d'envoi", 'pieces_deadline' => 'délai des pièces administratives',
        ]);

        $market->fill($data);
    }

    private function fileRule(): Exists
    {
        return Rule::exists('files', 'id')->where('structure_id', $this->current->id());
    }
}

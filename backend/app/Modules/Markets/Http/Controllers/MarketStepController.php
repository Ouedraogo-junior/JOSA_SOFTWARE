<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Documents\Services\DocumentNumbers;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBond;
use App\Modules\Markets\Services\MarketPresenter;
use App\Modules\Markets\Support\MarketSteps;
use App\Modules\Settings\Models\Bank;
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
                'administratif' => $this->administrative($request, $market),
                'resultat' => $this->result($request, $market, $complete),
                'contrat' => $this->contract($request, $market, $complete),
                'enregistrement' => $this->registration($request, $market, $complete),
                'financement' => $this->funding($request, $market, $complete),
                'execution' => $this->execution($request, $market, $complete),
                'paiement' => $this->payment($request, $market, $complete),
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
     * Étape 5 : date et heure de dépôt, lieu.
     * Le tableau des soumissionnaires s'enregistre par lot (/bids) ; il se complète après l'ouverture des plis.
     */
    private function submission(Request $request, Market $market, bool $complete): void
    {
        $data = $request->validate([
            'submitted_at' => [$complete ? 'required' : 'nullable', 'date'],
            'submission_place' => ['nullable', 'string', 'max:255'],
        ], ['submitted_at.required' => "Indiquez la date et l'heure de dépôt de l'offre."], [
            'submitted_at' => 'date de dépôt', 'submission_place' => 'lieu de dépôt',
        ]);

        $market->fill($data);
    }

    /**
     * Étape 6 (facultative) : délai fixé par l'autorité, destinataire du bordereau d'envoi (généré),
     * bordereau signé et accusé de réception. Les pièces elles-mêmes s'enregistrent par /admin-pieces.
     */
    private function administrative(Request $request, Market $market): void
    {
        $data = $request->validate([
            'pieces_deadline' => ['nullable', 'date'],
            'dispatch_recipient' => ['nullable', 'string', 'max:255'],
            'dispatch_salutation_id' => ['nullable', Rule::exists('salutations', 'id')->where('structure_id', $this->current->id())],
            'dispatch_file_id' => ['nullable', $this->fileRule()],
            'receipt_file_id' => ['nullable', $this->fileRule()],
        ], [], [
            'pieces_deadline' => 'délai des pièces administratives', 'dispatch_recipient' => 'destinataire',
            'dispatch_salutation_id' => "formule d'appel", 'dispatch_file_id' => "bordereau d'envoi signé", 'receipt_file_id' => 'accusé de réception',
        ]);

        $market->fill($data);
    }

    /**
     * Étape 6 : résultat par lot. Non retenu : remarques et contestation (le marché passe « perdu » ou
     * « en recours »). Retenu : quantités et prix ajustés, puis proforma ; l'offre déposée reste intacte.
     */
    private function result(Request $request, Market $market, bool $complete): void
    {
        $lotIds = $market->lots->pluck('id')->all();
        $itemIds = $market->lots->flatMap->items->pluck('id')->all();
        $data = $request->validate([
            'lots' => ['sometimes', 'array'],
            'lots.*.id' => ['required', Rule::in($lotIds)],
            'lots.*.result' => ['nullable', Rule::in(['retenu', 'non_retenu'])],
            'adjustments' => ['sometimes', 'array'],
            'adjustments.*.id' => ['required', Rule::in($itemIds)],
            'adjustments.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'adjustments.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'result_remarks' => ['nullable', 'string', 'max:5000'],
            'appeal_arguments' => ['nullable', 'string', 'max:20000'],
            'appeal_date' => ['nullable', 'date'],
            'appeal_status' => ['nullable', Rule::in(['en_cours', 'accepte', 'rejete'])],
            'appeal_file_id' => ['nullable', $this->fileRule()],
        ], [], [
            'result_remarks' => 'remarques', 'appeal_arguments' => 'arguments de la contestation', 'appeal_date' => 'date du recours',
            'appeal_status' => 'suite du recours', 'appeal_file_id' => 'recours',
        ]);

        foreach ($data['lots'] ?? [] as $row) {
            $market->lots->firstWhere('id', $row['id'])->update(['result' => $row['result'] ?? null]);
        }
        $items = $market->lots->flatMap->items->keyBy('id');
        foreach ($data['adjustments'] ?? [] as $row) {
            $item = $items[$row['id']];
            // Une valeur égale à l'offre n'est pas un ajustement.
            $item->update([
                'awarded_quantity' => (float) $row['quantity'] === (float) $item->quantity ? null : $row['quantity'],
                'awarded_unit_price' => (int) $row['unit_price'] === $item->unit_price ? null : $row['unit_price'],
            ]);
        }
        $market->fill(collect($data)->except(['lots', 'adjustments'])->all());

        $market->load('lots.items');
        $won = $market->wonLots();
        $pending = $market->lots->whereNull('result')->count();

        if ($won->isEmpty()) {
            if ($complete) {
                throw ValidationException::withMessages(['lots' => "Aucun lot retenu : le marché s'arrête à cette étape."]);
            }
            $contested = $market->appeal_arguments && $market->appeal_status !== 'rejete';
            $market->status = $pending ? 'resultat_attendu' : ($contested ? 'en_recours' : 'perdu');

            return;
        }

        $market->status = 'resultat_attendu';
        if ($complete && ! $market->proforma_number) {
            $market->proforma_number = app(DocumentNumbers::class)->next('proforma');
            $market->proforma_date = now()->toDateString();
        }
    }

    /**
     * Étape 7 : contrat reçu, signé et renvoyé, revenu avec l'ordre de service ;
     * la date de l'ordre de service est le début d'exécution (compte à rebours).
     */
    private function contract(Request $request, Market $market, bool $complete): void
    {
        $data = $request->validate([
            'contract_received_on' => ['nullable', 'date'],
            'contract_sent_on' => ['nullable', 'date', 'after_or_equal:contract_received_on'],
            'contract_returned_on' => ['nullable', 'date', 'after_or_equal:contract_sent_on'],
            'service_order_on' => [$complete ? 'required' : 'nullable', 'date'],
            'contract_file_id' => ['nullable', $this->fileRule()],
            'service_order_file_id' => ['nullable', $this->fileRule()],
        ], [
            'service_order_on.required' => "Saisissez la date de l'ordre de service : elle lance l'exécution.",
            'contract_sent_on.after_or_equal' => 'Le renvoi ne peut pas précéder la réception du contrat.',
            'contract_returned_on.after_or_equal' => 'Le retour ne peut pas précéder le renvoi du contrat.',
        ], [
            'contract_received_on' => 'date de réception', 'contract_sent_on' => 'date de renvoi', 'contract_returned_on' => 'date de retour',
            'service_order_on' => "date de l'ordre de service", 'contract_file_id' => 'contrat signé', 'service_order_file_id' => 'ordre de service',
        ]);

        $market->fill($data);
    }

    /**
     * Étape 8 : l'agent saisit la date, la base (HTVA/TTC) et le droit d'enregistrement ;
     * l'administrateur valide (POST …/registration/validate) et la dépense est créée.
     */
    private function registration(Request $request, Market $market, bool $complete): void
    {
        if ($market->registration_validated_at) {
            if ($complete) {
                return;
            }
            abort(409, "L'enregistrement est déjà validé par l'administrateur.");
        }

        $data = $request->validate([
            'registration_on' => ['nullable', 'date'],
            'registration_base' => ['nullable', Rule::in(['HTVA', 'TTC'])],
            'registration_duty' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ], [], ['registration_on' => "date d'enregistrement", 'registration_base' => 'base de calcul', 'registration_duty' => "droit d'enregistrement"]);
        $market->fill($data);

        if ($complete) {
            throw ValidationException::withMessages(['registration_on' => "L'enregistrement doit d'abord être validé par l'administrateur."]);
        }
    }

    /**
     * Étape 9 : origine des fonds, banque, montant accordé, date, accord joint.
     * Prêt ou préfinancement : taux, durée et frais ; les intérêts et frais deviennent une dépense du marché
     * (soumise à validation), et l'échéance de remboursement déclenche un rappel.
     */
    private function funding(Request $request, Market $market, bool $complete): void
    {
        $loan = in_array($request->input('funding_origin'), ['pret', 'prefinancement'], true);
        $data = $request->validate([
            'funding_origin' => [$complete ? 'required' : 'nullable', Rule::in(array_keys(Market::FUNDING_ORIGINS))],
            'funding_bank_id' => [$complete && $loan ? 'required' : 'nullable', Rule::exists('banks', 'id')->where('structure_id', $this->current->id())],
            'funding_amount' => [$complete ? 'required' : 'nullable', 'integer', 'min:0', 'max:999999999999'],
            'funding_on' => [$complete ? 'required' : 'nullable', 'date'],
            'funding_file_id' => ['nullable', $this->fileRule()],
            'funding_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'funding_months' => ['nullable', 'integer', 'min:0', 'max:360'],
            'funding_fees' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'funding_repayment_on' => ['nullable', 'date', 'after_or_equal:funding_on'],
        ], [
            'funding_bank_id.required' => 'Choisissez la banque qui accorde le prêt ou le préfinancement.',
            'funding_repayment_on.after_or_equal' => "L'échéance ne peut pas précéder la date de financement.",
        ], [
            'funding_origin' => 'origine des fonds', 'funding_bank_id' => 'banque', 'funding_amount' => 'montant accordé',
            'funding_on' => 'date de financement', 'funding_file_id' => 'accord de la banque', 'funding_rate' => "taux d'intérêt",
            'funding_months' => 'durée', 'funding_fees' => 'frais de dossier', 'funding_repayment_on' => 'échéance de remboursement',
        ]);

        if (! $loan) {
            // Sans prêt, pas d'intérêts ni d'échéance ; la banque reste possible pour « Autre ».
            $data = array_merge($data, ['funding_rate' => null, 'funding_months' => null, 'funding_fees' => null, 'funding_repayment_on' => null]);
            if (($data['funding_origin'] ?? null) === 'fonds_propres') {
                $data['funding_bank_id'] = null;
            }
        }
        $market->fill($data);

        $bank = $market->funding_bank_id ? Bank::whereKey($market->funding_bank_id)->value('name') : null;
        $what = $market->funding_origin === 'pret' ? 'du prêt' : 'du préfinancement';
        $this->recorder->syncFor($market, 'interets', [
            'label' => "Intérêts et frais {$what} — ".$this->who($market),
            'amount' => $market->fundingInterest() + (int) ($market->funding_fees ?? 0),
            'spent_on' => ($market->funding_repayment_on ?? $market->funding_on ?? now())->toDateString(),
            'beneficiary' => $bank,
            'subject' => $market,
        ]);
    }

    /**
     * Étape 10 : exécution locale ou extérieure (fournisseur, transport, douane : chaque coût devient une dépense
     * à valider), livraisons (/deliveries), réceptions et PV qui marque la fin du marché, facture définitive.
     */
    private function execution(Request $request, Market $market, bool $complete): void
    {
        $text = ['nullable', 'string', 'max:255'];
        $money = ['nullable', 'integer', 'min:0', 'max:999999999999'];
        $data = $request->validate([
            'execution_type' => ['nullable', Rule::in(['locale', 'exterieure'])],
            'execution_external' => ['nullable', 'array'],
            'execution_external.supplier.name' => $text, 'execution_external.supplier.country' => $text,
            'execution_external.supplier.proforma' => $text, 'execution_external.supplier.currency' => ['nullable', 'string', 'max:10'],
            'execution_external.supplier.currency_amount' => ['nullable', 'numeric', 'min:0'], 'execution_external.supplier.amount' => $money,
            'execution_external.supplier.lead_time' => $text,
            'execution_external.transport.mode' => $text, 'execution_external.transport.forwarder' => $text,
            'execution_external.transport.amount' => $money, 'execution_external.transport.shipped_on' => ['nullable', 'date'],
            'execution_external.transport.eta' => ['nullable', 'date'],
            'execution_external.customs.declarant' => $text, 'execution_external.customs.amount' => $money,
            'execution_external.customs.cleared_on' => ['nullable', 'date'], 'execution_external.customs.documents' => $text,
            'execution_external.delivery.place' => $text, 'execution_external.delivery.arrived_on' => ['nullable', 'date'],
            'execution_external.delivery.condition' => $text,
            'technical_reception_on' => ['nullable', 'date'],
            'reception_on' => ['nullable', 'date'],
            'reception_pv_on' => [$complete ? 'required' : 'nullable', 'date', 'before_or_equal:today',
                ...($market->service_order_on ? ['after_or_equal:'.$market->service_order_on->toDateString()] : [])],
            'reception_pv_file_id' => ['nullable', $this->fileRule()],
        ], [
            'reception_pv_on.required' => "Saisissez la date du PV de réception : elle marque la fin de l'exécution.",
            'reception_pv_on.after_or_equal' => "Le PV de réception ne peut pas précéder l'ordre de service.",
            'reception_pv_on.before_or_equal' => 'Le PV de réception ne peut pas être dans le futur.',
        ], [
            'technical_reception_on' => 'réception technique', 'reception_on' => 'réception', 'reception_pv_on' => 'date du PV de réception',
            'reception_pv_file_id' => 'PV de réception', 'execution_external.supplier.amount' => 'prix des fournitures',
            'execution_external.transport.amount' => 'coût du transport', 'execution_external.customs.amount' => 'droits et taxes',
        ]);

        // Seules les rubriques connues sont gardées.
        if (array_key_exists('execution_external', $data)) {
            $data['execution_external'] = collect(['supplier', 'transport', 'customs', 'delivery'])
                ->mapWithKeys(fn ($k) => [$k => array_filter($data['execution_external'][$k] ?? [], fn ($v) => $v !== null && $v !== '')])
                ->all();
        }
        $market->fill($data);

        // Coûts de l'exécution extérieure : une dépense par rubrique ; en exécution locale, les demandes en attente sont retirées.
        $ext = $market->execution_type === 'exterieure' ? ($market->execution_external ?? []) : [];
        $today = now()->toDateString();
        $supplier = $ext['supplier'] ?? [];
        $this->recorder->syncFor($market, 'marchandises', [
            'label' => 'Achat des fournitures à l’extérieur'.(! empty($supplier['name']) ? ' — '.$supplier['name'] : '').(! empty($supplier['country']) ? ' ('.$supplier['country'].')' : ''),
            'amount' => (int) ($supplier['amount'] ?? 0), 'spent_on' => $today, 'beneficiary' => $supplier['name'] ?? null, 'subject' => $market,
        ]);
        $transport = $ext['transport'] ?? [];
        $this->recorder->syncFor($market, 'transport', [
            'label' => 'Transport international'.(! empty($transport['mode']) ? ' ('.$transport['mode'].')' : '').' — '.$this->who($market),
            'amount' => (int) ($transport['amount'] ?? 0), 'spent_on' => $transport['shipped_on'] ?? $today,
            'beneficiary' => $transport['forwarder'] ?? null, 'subject' => $market,
        ]);
        $customs = $ext['customs'] ?? [];
        $this->recorder->syncFor($market, 'douane', [
            'label' => 'Droits et taxes de douane — '.$this->who($market),
            'amount' => (int) ($customs['amount'] ?? 0), 'spent_on' => $customs['cleared_on'] ?? $today,
            'beneficiary' => $customs['declarant'] ?? 'Direction Générale des Douanes', 'subject' => $market,
        ]);

        if ($complete && ! $market->invoice_number) {
            $market->invoice_number = app(DocumentNumbers::class)->next('invoice');
            $market->invoice_date = now()->toDateString();
        }
    }

    /**
     * Étape 11 : décompte (pénalités modifiables, impôts retenus par l'autorité) ; les encaissements passent
     * par /receipts. « Terminer » clôture le marché ; s'il reste à percevoir, il faut le confirmer (force).
     */
    private function payment(Request $request, Market $market, bool $complete): void
    {
        $data = $request->validate([
            'penalty_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'withheld_taxes' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
        ], [], ['penalty_amount' => 'pénalités', 'withheld_taxes' => 'impôts retenus']);
        // Pénalités égales au calcul : on garde le calcul (il suivra le retard).
        if (array_key_exists('penalty_amount', $data) && $data['penalty_amount'] !== null) {
            $market->penalty_amount = null;
            if ((int) $data['penalty_amount'] !== $market->settlement()['penalty_proposed']) {
                $market->penalty_amount = $data['penalty_amount'];
            }
        } elseif (array_key_exists('penalty_amount', $data)) {
            $market->penalty_amount = null;
        }
        if (array_key_exists('withheld_taxes', $data)) {
            $market->withheld_taxes = $data['withheld_taxes'];
        }

        if ($complete) {
            $market->unsetRelation('receipts');
            $s = $market->settlement();
            if ($s['pending'] > 0) {
                throw ValidationException::withMessages(['receipts' => 'Validez ou supprimez les encaissements en attente avant de clôturer.']);
            }
            if ($s['remaining'] > 0 && ! $request->boolean('force')) {
                throw ValidationException::withMessages(['remaining' => 'Il reste '.number_format($s['remaining'], 0, ',', ' ').' FCFA à percevoir : confirmez la clôture.']);
            }
            $market->closed_at = now();
        }
    }

    private function who(Market $market): string
    {
        $market->loadMissing('authority');

        return $market->authority->acronym ?: $market->authority->name;
    }

    private function fileRule(): Exists
    {
        return Rule::exists('files', 'id')->where('structure_id', $this->current->id());
    }
}

<?php

namespace App\Modules\Markets\Services;

use App\Modules\Administrative\Services\AdminPieceOverview;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBid;
use App\Modules\Markets\Models\MarketItem;
use App\Modules\Markets\Models\MarketLot;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Ce que l'API renvoie pour un marché : version courte (liste) ou complète (fiche). */
class MarketPresenter
{
    public const LIST_WITH = ['authority:id,name,acronym,city', 'procedureType:id,name', 'lots.items'];

    public const DETAIL_WITH = [
        'authority', 'procedureType:id,name', 'lots.items', 'purchaseFile', 'files.file',
        'bond.bank:id,name', 'bond.salutation:id,name', 'bond.file', 'bond.specsFile', 'bond.templateFile', 'bond.noticeFile',
        'receiptFile', 'dispatchFile', 'bids.competitor:id,name', 'adminPieces.file',
        'appealFile', 'contractFile', 'serviceOrderFile', 'registrationValidator:id,name',
        'fundingBank:id,name', 'fundingFile', 'receptionPvFile', 'deliveries.lines', 'deliveries.signedFile',
        'receipts.file', 'receipts.validator:id,name',
    ];

    public function __construct(private CurrentStructure $current) {}

    public function summary(Market $m): array
    {
        $step = MarketSteps::get($m->current_step);

        return [
            'id' => $m->id,
            'title' => $m->title,
            'notice_reference' => $m->notice_reference,
            'authority' => $m->authority?->only(['id', 'name', 'acronym', 'city']),
            'procedure_type' => $m->procedureType?->only(['id', 'name']),
            'status' => $m->status,
            'status_label' => MarketSteps::STATUSES[$m->status] ?? $m->status,
            'current_step' => $m->current_step,
            'current_step_number' => MarketSteps::index($m->current_step) + 1,
            'current_step_title' => $step['title'] ?? null,
            'deposit_deadline' => $m->deposit_deadline?->format('Y-m-d H:i'),
            'deposit_days_left' => $m->depositDaysLeft(),
            // Offre déposée dès que les étapes de préparation (1 à 4) sont passées.
            'submitted' => $m->status !== 'preparation',
            'amounts_mode' => $m->amounts_mode,
            'lots_count' => $m->lots->count(),
            'offer_amount' => $m->amounts($m->totalHt())['offer'],
            'budget' => $m->budget,
            'execution_end' => $m->executionEnd()?->toDateString(),
            'execution_days_left' => $m->isDone('execution') || $m->reception_pv_on ? null : $m->executionDaysLeft(),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    /** Dépenses créées par le logiciel pour ce marché, par catégorie : leur état s'affiche à côté de la saisie. */
    private function autoExpenses(Market $m): array|\stdClass
    {
        return Expense::with('category:id,code')
            ->where('source_type', $m->getMorphClass())->where('source_id', $m->id)->where('is_auto', true)
            ->get(['id', 'expense_category_id', 'amount', 'status'])
            ->mapWithKeys(fn (Expense $e) => [$e->category->code => ['id' => $e->id, 'amount' => $e->amount, 'status' => $e->status]])
            ->all() ?: new \stdClass;
    }

    /**
     * Les pièces administratives : état dans le dossier de la structure, puis, pour ce marché,
     * incluse ou non dans l'envoi, nombre d'exemplaires, fichier propre au marché et date de remise.
     */
    private function adminPieces(Market $m): array
    {
        $rows = $m->adminPieces->keyBy('admin_piece_type_id');

        return collect(app(AdminPieceOverview::class)->rows())->map(function ($row) use ($rows) {
            $mine = $rows->get($row['type']['id']);

            return [
                'type' => $row['type'],
                'company_status' => $row['status'],
                'file' => $row['piece']['file'] ?? null,
                'included' => $mine?->included ?? true,
                'copies' => $mine?->copies ?? 1,
                'market_file_id' => $mine?->file_id,
                'market_file' => $mine?->file,
                'provided_at' => $mine?->provided_at?->toDateString(),
            ];
        })->all();
    }

    /** Destinataire proposé pour le bordereau d'envoi : la personne responsable des marchés de l'autorité. */
    public static function defaultRecipient(Market $m): string
    {
        $a = $m->authority;
        $who = $a ? ($a->acronym ?: $a->name) : '';

        return trim("Directeur des Marchés Publics du {$who}");
    }

    /**
     * Dossier de paiement (étape 12) : chaque pièce vient d'un fichier joint ici, sinon d'une pièce déjà
     * présente dans le logiciel (PV et contrat des étapes précédentes, bordereau signé, attestation AJE du dossier).
     */
    public function paymentDossier(Market $m): array
    {
        $joined = $m->files->where('step', 'paiement')->keyBy('label');
        $aje = collect(app(AdminPieceOverview::class)->rows())->first(fn ($r) => $r['type']['code'] === 'AJE');
        $ajeOk = $aje && ! in_array($aje['status'], ['manquante', 'expiree'], true) && ! empty($aje['piece']['file']);
        $signed = $m->deliveries->first(fn ($d) => $d->signed_file_id);

        $auto = [
            'aje' => $ajeOk ? ['file' => $aje['piece']['file'], 'source' => 'Dossier administratif de la structure'
                .(! empty($aje['piece']['expires_at']) ? " (valable jusqu'au ".Carbon::parse($aje['piece']['expires_at'])->format('d/m/Y').')' : '')] : null,
            'pv' => $m->receptionPvFile ? ['file' => $m->receptionPvFile, 'source' => 'PV joint à l’étape Exécution'] : null,
            'livraison' => $signed ? ['file' => $signed->signedFile, 'source' => 'Bordereau signé joint à l’étape Exécution'] : null,
            'contrat' => $m->contractFile ? ['file' => $m->contractFile, 'source' => 'Contrat joint à l’étape Contrat et OS'] : null,
            'facture' => null,
        ];

        return collect(MarketSteps::PAYMENT_PIECES)->map(function ($label, $key) use ($joined, $auto) {
            $own = $joined->get($key);

            return [
                'key' => $key,
                'label' => $label,
                'attachment_id' => $own?->id,
                'file' => $own?->file ?? $auto[$key]['file'] ?? null,
                'source' => $own ? 'joint' : ($auto[$key] ? 'auto' : null),
                'source_label' => $own ? null : ($auto[$key]['source'] ?? null),
            ];
        })->values()->all();
    }

    /**
     * Historique des concurrents de ce marché sur les autres marchés :
     * nombre de rencontres et écart moyen de leur offre par rapport à la nôtre (même lot).
     */
    private function competitorHistory(Market $m): array
    {
        $ids = $m->bids->pluck('competitor_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $rows = DB::table('market_bids as b')
            ->join('market_bids as s', fn ($j) => $j->on('s.market_lot_id', '=', 'b.market_lot_id')->where('s.is_self', true))
            ->whereIn('b.competitor_id', $ids)
            ->where('b.market_id', '!=', $m->id)
            ->get(['b.competitor_id', 'b.market_id', DB::raw('coalesce(b.amount_corrected, b.amount_read) as theirs'),
                DB::raw('coalesce(s.amount_corrected, s.amount_read) as ours')]);

        return $ids->mapWithKeys(function ($id) use ($rows) {
            $mine = $rows->where('competitor_id', $id);
            $gaps = $mine->filter(fn ($r) => $r->theirs && $r->ours)->map(fn ($r) => ($r->theirs / $r->ours - 1) * 100);

            return [$id => [
                'markets' => $mine->pluck('market_id')->unique()->count(),
                'average_gap' => $gaps->isEmpty() ? null : round($gaps->avg(), 1),
            ]];
        })->all();
    }

    public function detail(Market $m): array
    {
        $isAdmin = $this->current->isAdmin();
        $bond = $m->bond;
        $delivered = $m->deliveredQuantities();

        return $this->summary($m) + [
            'contracting_authority_id' => $m->contracting_authority_id,
            'procedure_type_id' => $m->procedure_type_id,
            'notice_date' => $m->notice_date?->toDateString(),
            'review' => $m->review,
            'funding_source' => $m->funding_source,
            'file_price' => $m->file_price,
            'bond_amount' => $m->bond_amount,
            'execution_days' => $m->execution_days,
            'additives' => $m->additives,
            'discount' => $m->discount,
            'completed_steps' => $m->completed_steps ?? [],
            'purchased_on' => $m->purchased_on?->toDateString(),
            'purchase_amount' => $m->purchase_amount,
            'purchase_file_id' => $m->purchase_file_id,
            'purchase_file' => $m->purchaseFile,
            'technical_pieces' => $m->technical_pieces ?? [],
            'technical_catalog' => collect(MarketSteps::TECHNICAL_PIECES)->map(fn ($label, $key) => compact('key', 'label'))->values(),
            'lots' => $m->lots->map(fn (MarketLot $l) => [
                'id' => $l->id,
                'position' => $l->position,
                'name' => $l->name,
                'result' => $l->result,
                'items' => $l->items->map(fn (MarketItem $i) => $i->toArray() + ['total_ht' => $i->totalHt(), 'awarded_total' => $i->awardedTotal(),
                    'delivered_quantity' => $delivered[$i->id] ?? 0])->values(),
                'totals' => $m->amounts($l->totalHt()),
                'awarded_totals' => $m->amounts($l->awardedHt()),
            ])->values(),
            'totals' => $m->amounts($m->totalHt()),
            'bond' => $bond ? $bond->toArray() : null,
            'files' => $m->files->map(fn ($f) => ['id' => $f->id, 'step' => $f->step, 'label' => $f->label, 'file' => $f->file])->values(),
            'steps' => MarketSteps::states($m, $isAdmin),
            'submitted_at' => $m->submitted_at?->format('Y-m-d H:i'),
            'submission_place' => $m->submission_place,
            'receipt_file_id' => $m->receipt_file_id,
            'receipt_file' => $m->receiptFile,
            'dispatch_file_id' => $m->dispatch_file_id,
            'dispatch_file' => $m->dispatchFile,
            'pieces_deadline' => $m->pieces_deadline?->toDateString(),
            'dispatch_recipient' => $m->dispatch_recipient,
            'dispatch_recipient_default' => self::defaultRecipient($m),
            'dispatch_salutation_id' => $m->dispatch_salutation_id,
            'payment_dossier' => $this->paymentDossier($m),
            'bids' => $m->bids->map(fn (MarketBid $b) => $b->only(['id', 'market_lot_id', 'is_self', 'amount_read', 'amount_corrected', 'observations'])
                + ['competitor' => $b->competitor?->only(['id', 'name'])])->values(),
            'admin_pieces' => $this->adminPieces($m),
            'awarded_totals' => $m->amounts($m->awardedHt()),
            'result_remarks' => $m->result_remarks,
            'appeal_arguments' => $m->appeal_arguments,
            'appeal_date' => $m->appeal_date?->toDateString(),
            'appeal_status' => $m->appeal_status,
            'appeal_file_id' => $m->appeal_file_id,
            'appeal_file' => $m->appealFile,
            'proforma_number' => $m->proforma_number,
            'proforma_date' => $m->proforma_date?->toDateString(),
            'contract_received_on' => $m->contract_received_on?->toDateString(),
            'contract_sent_on' => $m->contract_sent_on?->toDateString(),
            'contract_returned_on' => $m->contract_returned_on?->toDateString(),
            'service_order_on' => $m->service_order_on?->toDateString(),
            'contract_file_id' => $m->contract_file_id,
            'contract_file' => $m->contractFile,
            'service_order_file_id' => $m->service_order_file_id,
            'service_order_file' => $m->serviceOrderFile,
            'registration_on' => $m->registration_on?->toDateString(),
            'registration' => $m->registration() + [
                'validated_at' => $m->registration_validated_at?->toIso8601String(),
                'validated_by' => $m->registrationValidator?->name,
            ],
            'funding_origin' => $m->funding_origin,
            'funding_origins' => Market::FUNDING_ORIGINS,
            'funding_bank_id' => $m->funding_bank_id,
            'funding_bank' => $m->fundingBank?->only(['id', 'name']),
            'funding_amount' => $m->funding_amount,
            'funding_on' => $m->funding_on?->toDateString(),
            'funding_file_id' => $m->funding_file_id,
            'funding_file' => $m->fundingFile,
            'funding_rate' => $m->funding_rate,
            'funding_months' => $m->funding_months,
            'funding_fees' => $m->funding_fees,
            'funding_repayment_on' => $m->funding_repayment_on?->toDateString(),
            'funding_interest' => $m->fundingInterest(),
            'execution_type' => $m->execution_type,
            'execution_external' => $m->execution_external ?: new \stdClass,
            'technical_reception_on' => $m->technical_reception_on?->toDateString(),
            'reception_on' => $m->reception_on?->toDateString(),
            'reception_pv_on' => $m->reception_pv_on?->toDateString(),
            'reception_pv_file_id' => $m->reception_pv_file_id,
            'reception_pv_file' => $m->receptionPvFile,
            'deliveries' => $m->deliveries->map(fn ($d) => [
                'id' => $d->id, 'number' => $d->number, 'delivered_on' => $d->delivered_on->toDateString(), 'place' => $d->place,
                'receiver' => $d->receiver, 'signed_file_id' => $d->signed_file_id, 'signed_file' => $d->signedFile,
                'lines' => $d->lines->map(fn ($l) => ['item_id' => $l->market_item_id, 'quantity' => $l->quantity])->values(),
            ])->values(),
            'invoice_number' => $m->invoice_number,
            'invoice_date' => $m->invoice_date?->toDateString(),
            'delay_days' => $m->delayDays(),
            'settlement' => $m->settlement(),
            'receipts' => $m->receipts->map(fn ($r) => $r->only(['id', 'kind', 'amount', 'mode', 'reference', 'file_id']) + [
                'received_on' => $r->received_on->toDateString(), 'file' => $r->file,
                'validated_at' => $r->validated_at?->toIso8601String(), 'validated_by' => $r->validator?->name,
            ])->values(),
            'margin' => $isAdmin ? $m->margin() : null,
            'auto_expenses' => $this->autoExpenses($m),
            'closed_at' => $m->closed_at?->toIso8601String(),
            'competitor_history' => $this->competitorHistory($m),
            'can_delete' => $isAdmin,
        ];
    }
}

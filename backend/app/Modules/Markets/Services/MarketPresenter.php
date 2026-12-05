<?php

namespace App\Modules\Markets\Services;

use App\Modules\Administrative\Services\AdminPieceOverview;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBid;
use App\Modules\Markets\Models\MarketItem;
use App\Modules\Markets\Models\MarketLot;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Support\Facades\DB;

/** Ce que l'API renvoie pour un marché : version courte (liste) ou complète (fiche). */
class MarketPresenter
{
    public const LIST_WITH = ['authority:id,name,acronym,city', 'procedureType:id,name', 'lots.items'];

    public const DETAIL_WITH = [
        'authority', 'procedureType:id,name', 'lots.items', 'purchaseFile', 'files.file',
        'bond.bank:id,name', 'bond.salutation:id,name', 'bond.file', 'bond.specsFile', 'bond.templateFile', 'bond.noticeFile',
        'receiptFile', 'dispatchFile', 'bids.competitor:id,name', 'adminPieces',
        'appealFile', 'contractFile', 'serviceOrderFile', 'registrationValidator:id,name',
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
            'execution_days_left' => $m->isDone('execution') ? null : $m->executionDaysLeft(),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    /** Les pièces exigées, leur état dans le dossier de la structure et leur remise à l'autorité. */
    private function adminPieces(Market $m): array
    {
        $provided = $m->adminPieces->keyBy('admin_piece_type_id');

        return collect(app(AdminPieceOverview::class)->rows())->map(fn ($row) => [
            'type' => $row['type'],
            'company_status' => $row['status'],
            'file' => $row['piece']['file'] ?? null,
            'provided_at' => $provided->get($row['type']['id'])?->provided_at?->toDateString(),
        ])->all();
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
                'items' => $l->items->map(fn (MarketItem $i) => $i->toArray() + ['total_ht' => $i->totalHt(), 'awarded_total' => $i->awardedTotal()])->values(),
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
            'competitor_history' => $this->competitorHistory($m),
            'can_delete' => $isAdmin,
        ];
    }
}

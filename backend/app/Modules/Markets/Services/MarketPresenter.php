<?php

namespace App\Modules\Markets\Services;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketItem;
use App\Modules\Markets\Models\MarketLot;
use App\Modules\Markets\Support\MarketSteps;

/** Ce que l'API renvoie pour un marché : version courte (liste) ou complète (fiche). */
class MarketPresenter
{
    public const LIST_WITH = ['authority:id,name,acronym,city', 'procedureType:id,name', 'lots.items'];

    public const DETAIL_WITH = [
        'authority', 'procedureType:id,name', 'lots.items', 'purchaseFile', 'files.file',
        'bond.bank:id,name', 'bond.salutation:id,name', 'bond.file', 'bond.specsFile', 'bond.templateFile', 'bond.noticeFile',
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
            'created_at' => $m->created_at?->toIso8601String(),
        ];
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
                'items' => $l->items->map(fn (MarketItem $i) => $i->toArray() + ['total_ht' => $i->totalHt()])->values(),
                'totals' => $m->amounts($l->totalHt()),
            ])->values(),
            'totals' => $m->amounts($m->totalHt()),
            'bond' => $bond ? $bond->toArray() : null,
            'files' => $m->files->map(fn ($f) => ['id' => $f->id, 'step' => $f->step, 'label' => $f->label, 'file' => $f->file])->values(),
            'steps' => MarketSteps::states($m, $isAdmin),
            'can_delete' => $isAdmin,
        ];
    }
}

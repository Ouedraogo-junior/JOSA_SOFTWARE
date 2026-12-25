<?php

namespace App\Modules\Markets\Models;

use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Markets\Support\MarketSteps;
use App\Modules\Settings\Models\Bank;
use App\Modules\Settings\Models\ProcedureType;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

class Market extends Model
{
    use BelongsToStructure;

    protected $fillable = [
        'title', 'procedure_type_id', 'contracting_authority_id', 'notice_reference', 'notice_date', 'review',
        'funding_source', 'file_price', 'budget', 'bond_amount', 'execution_days', 'deposit_deadline',
        'amounts_mode', 'additives', 'discount', 'completed_steps', 'current_step', 'status',
        'purchased_on', 'purchase_amount', 'purchase_file_id', 'technical_pieces', 'created_by',
        'submitted_at', 'submission_place', 'receipt_file_id', 'dispatch_file_id', 'pieces_deadline', 'dispatch_recipient', 'dispatch_salutation_id',
        'result_remarks', 'appeal_arguments', 'appeal_date', 'appeal_status', 'appeal_file_id', 'proforma_number', 'proforma_date',
        'contract_received_on', 'contract_sent_on', 'contract_returned_on', 'service_order_on', 'contract_file_id', 'service_order_file_id',
        'registration_on', 'registration_base', 'registration_duty', 'registration_rate', 'registration_total',
        'registration_validated_at', 'registration_validated_by',
        'funding_origin', 'funding_bank_id', 'funding_amount', 'funding_on', 'funding_file_id', 'funding_rate', 'funding_months',
        'funding_fees', 'funding_repayment_on',
        'execution_type', 'execution_external', 'technical_reception_on', 'reception_on', 'reception_pv_on', 'reception_pv_file_id',
        'invoice_number', 'invoice_date', 'penalty_amount', 'withheld_taxes', 'closed_at',
    ];

    /** Origines des fonds (étape 9) ; les deux dernières portent des intérêts. */
    public const FUNDING_ORIGINS = [
        'fonds_propres' => 'Fonds propres',
        'prefinancement' => 'Préfinancement bancaire',
        'pret' => 'Prêt bancaire',
        'autre' => 'Autre',
    ];

    protected $casts = [
        'notice_date' => 'date:Y-m-d',
        'deposit_deadline' => 'datetime:Y-m-d H:i',
        'purchased_on' => 'date:Y-m-d',
        'submitted_at' => 'datetime:Y-m-d H:i',
        'pieces_deadline' => 'date:Y-m-d',
        'appeal_date' => 'date:Y-m-d',
        'proforma_date' => 'date:Y-m-d',
        'contract_received_on' => 'date:Y-m-d',
        'contract_sent_on' => 'date:Y-m-d',
        'contract_returned_on' => 'date:Y-m-d',
        'service_order_on' => 'date:Y-m-d',
        'registration_on' => 'date:Y-m-d',
        'registration_duty' => 'integer',
        'registration_rate' => 'float',
        'registration_total' => 'integer',
        'registration_validated_at' => 'datetime',
        'completed_steps' => 'array',
        'technical_pieces' => 'array',
        'file_price' => 'integer',
        'budget' => 'integer',
        'bond_amount' => 'integer',
        'execution_days' => 'integer',
        'purchase_amount' => 'integer',
        'funding_amount' => 'integer',
        'funding_on' => 'date:Y-m-d',
        'funding_rate' => 'float',
        'funding_months' => 'integer',
        'funding_fees' => 'integer',
        'funding_repayment_on' => 'date:Y-m-d',
        'execution_external' => 'array',
        'technical_reception_on' => 'date:Y-m-d',
        'reception_on' => 'date:Y-m-d',
        'reception_pv_on' => 'date:Y-m-d',
        'invoice_date' => 'date:Y-m-d',
        'penalty_amount' => 'integer',
        'withheld_taxes' => 'integer',
        'closed_at' => 'datetime',
    ];

    protected $hidden = ['structure_id'];

    protected $attributes = [
        'amounts_mode' => 'HTVA',
        'additives' => 'Néant',
        'discount' => 'NA',
        'current_step' => 'achat',
        'status' => 'preparation',
    ];

    public function authority(): BelongsTo
    {
        return $this->belongsTo(ContractingAuthority::class, 'contracting_authority_id');
    }

    public function procedureType(): BelongsTo
    {
        return $this->belongsTo(ProcedureType::class);
    }

    public function lots(): HasMany
    {
        return $this->hasMany(MarketLot::class)->orderBy('position')->orderBy('id');
    }

    public function bond(): HasOne
    {
        return $this->hasOne(MarketBond::class)->where('kind', 'soumission');
    }

    public function files(): HasMany
    {
        return $this->hasMany(MarketFile::class)->orderBy('id');
    }

    public function purchaseFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'purchase_file_id');
    }

    public function receiptFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'receipt_file_id');
    }

    public function dispatchFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'dispatch_file_id');
    }

    public function appealFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'appeal_file_id');
    }

    public function contractFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'contract_file_id');
    }

    public function serviceOrderFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'service_order_file_id');
    }

    public function registrationValidator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registration_validated_by');
    }

    public function fundingBank(): BelongsTo
    {
        return $this->belongsTo(Bank::class, 'funding_bank_id');
    }

    public function fundingFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'funding_file_id');
    }

    public function receptionPvFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'reception_pv_file_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(MarketDelivery::class)->orderBy('delivered_on')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(MarketReceipt::class)->orderBy('received_on')->orderBy('id');
    }

    /** Montant du marché dans son mode (HTVA ou TTC), après ajustements de l'étape 6. */
    public function awardedAmount(): int
    {
        return $this->amounts($this->awardedHt())['offer'];
    }

    /** Intérêts d'un prêt ou d'un préfinancement : montant × taux annuel × durée en mois / 12 (intérêts simples). */
    public function fundingInterest(): int
    {
        if (! in_array($this->funding_origin, ['pret', 'prefinancement'], true) || ! $this->funding_amount || ! $this->funding_rate || ! $this->funding_months) {
            return 0;
        }

        return (int) round($this->funding_amount * $this->funding_rate / 100 * $this->funding_months / 12);
    }

    /** Quantités livrées par article (toutes livraisons). */
    public function deliveredQuantities(): array
    {
        $this->loadMissing('deliveries.lines');
        $done = [];
        foreach ($this->deliveries as $d) {
            foreach ($d->lines as $l) {
                $done[$l->market_item_id] = ($done[$l->market_item_id] ?? 0) + $l->quantity;
            }
        }

        return $done;
    }

    /**
     * Jours de retard : fin réelle (PV de réception, sinon dernière livraison) moins la fin prévue.
     * Tant que l'exécution n'est pas finie, le retard court jusqu'à aujourd'hui.
     */
    public function delayDays(): int
    {
        $end = $this->executionEnd();
        if (! $end) {
            return 0;
        }
        $this->loadMissing('deliveries');
        $finish = $this->reception_pv_on ?? ($this->isDone('execution') ? $this->deliveries->last()?->delivered_on : null) ?? Carbon::today();

        return max(0, (int) $end->diffInDays($finish, false));
    }

    /**
     * Décompte de l'étape 11 : montant du marché − retenue de garantie − pénalités − impôts retenus = net attendu.
     * Pénalités proposées : montant × taux par jour × jours de retard, plafonnées ; modifiables (penalty_amount).
     */
    public function settlement(): array
    {
        $settings = app(SettingsService::class);
        $base = $this->awardedAmount();
        $retentionRate = (float) $settings->get('rates.retention');
        $retention = (int) round($base * $retentionRate / 100);
        $delay = $this->delayDays();
        $perDay = (float) $settings->get('rates.penalty_per_day');
        $cap = (float) $settings->get('rates.penalty_cap');
        $proposed = (int) round(min($base * $perDay / 100 * $delay, $base * $cap / 100));
        $penalty = $this->penalty_amount ?? $proposed;
        $taxes = (int) ($this->withheld_taxes ?? 0);
        $net = max(0, $base - $retention - $penalty - $taxes);

        $this->loadMissing('receipts');
        $valid = $this->receipts->filter->isValidated();
        $received = (int) $valid->where('kind', 'paiement')->sum('amount');
        $retentionReceived = (int) $valid->where('kind', 'retenue')->sum('amount');
        $months = (int) $settings->get('rates.retention_months');

        return [
            'base' => $base,
            'retention_rate' => $retentionRate,
            'retention' => $retention,
            'delay_days' => $delay,
            'penalty_per_day' => $perDay,
            'penalty_cap' => $cap,
            'penalty_proposed' => $proposed,
            'penalty' => $penalty,
            'penalty_overridden' => $this->penalty_amount !== null,
            'withheld_taxes' => $taxes,
            'net' => $net,
            'received' => $received,
            'pending' => (int) $this->receipts->reject->isValidated()->sum('amount'),
            'remaining' => max(0, $net - $received),
            'retention_due_on' => $this->reception_pv_on?->copy()->addMonths($months)->toDateString(),
            'retention_received' => $retentionReceived,
            'retention_remaining' => max(0, $retention - $retentionReceived),
        ];
    }

    /** Marge : encaissements validés (paiements et retenue restituée) moins les dépenses non rejetées du marché. */
    public function margin(): array
    {
        $this->loadMissing('receipts');
        $receipts = (int) $this->receipts->filter->isValidated()->sum('amount');
        $expenses = (int) $this->expenses()->where('status', '!=', Expense::REJECTED)->sum('amount');

        return ['receipts' => $receipts, 'expenses' => $expenses, 'margin' => $receipts - $expenses];
    }

    /** Lots retenus à l'étape 6. */
    public function wonLots()
    {
        return $this->lots->where('result', 'retenu')->values();
    }

    /** Montant HTVA attribué : lots retenus, quantités et prix ajustés. */
    public function awardedHt(): int
    {
        return (int) $this->wonLots()->sum(fn (MarketLot $l) => $l->awardedHt());
    }

    /** Fin d'exécution : date de l'ordre de service + délai d'exécution. */
    public function executionEnd(): ?Carbon
    {
        return $this->service_order_on && $this->execution_days
            ? $this->service_order_on->copy()->addDays($this->execution_days)
            : null;
    }

    /**
     * Calcul de l'étape 8 : frais = montant attribué (HTVA ou TTC) × taux d'enregistrement ;
     * total = frais + droit d'enregistrement saisi. Le taux est figé à la validation.
     */
    public function registration(): array
    {
        $settings = app(SettingsService::class);
        $base = $this->registration_base ?? $settings->get('rates.registration_base');
        $ht = $this->awardedHt();
        $amount = $base === 'TTC' ? $ht + (int) round($ht * (float) $settings->get('rates.vat') / 100) : $ht;
        $rate = $this->registration_rate ?? (float) $settings->get('rates.registration');
        $fees = (int) round($amount * $rate / 100);
        $duty = (int) ($this->registration_duty ?? 0);

        return compact('base', 'amount', 'rate', 'fees', 'duty') + ['total' => $fees + $duty];
    }

    public function executionDaysLeft(): ?int
    {
        $end = $this->executionEnd();

        return $end ? (int) Carbon::today()->diffInDays($end, false) : null;
    }

    public function bids(): HasMany
    {
        return $this->hasMany(MarketBid::class)->orderByDesc('is_self')->orderBy('position')->orderBy('id');
    }

    public function adminPieces(): HasMany
    {
        return $this->hasMany(MarketAdminPiece::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function expenses(): MorphMany
    {
        return $this->morphMany(Expense::class, 'subject');
    }

    public function isDone(string $step): bool
    {
        return in_array($step, $this->completed_steps ?? [], true);
    }

    /** Marque une étape terminée et recalcule l'étape en cours et le statut. */
    public function complete(string $step): void
    {
        $done = array_values(array_unique([...($this->completed_steps ?? []), $step]));
        $this->completed_steps = $done;
        $this->current_step = MarketSteps::current($done);
        $this->status = in_array('paiement', $done, true) ? 'cloture' : MarketSteps::status($this->current_step);
    }

    /** Montant HTVA de l'offre (tous lots). */
    public function totalHt(): int
    {
        return (int) $this->lots->sum(fn (MarketLot $l) => $l->totalHt());
    }

    /** Montant selon le mode du marché : HTVA, ou TTC avec la TVA des paramètres. */
    public function amounts(int $ht): array
    {
        $rate = (float) app(SettingsService::class)->get('rates.vat');
        $vat = $this->amounts_mode === 'TTC' ? (int) round($ht * $rate / 100) : 0;

        return ['ht' => $ht, 'vat_rate' => $rate, 'vat' => $vat, 'ttc' => $ht + $vat,
            'offer' => $this->amounts_mode === 'TTC' ? $ht + $vat : $ht];
    }

    /** Jours restants avant la date limite de dépôt (négatif : dépassée). */
    public function depositDaysLeft(): ?int
    {
        return $this->deposit_deadline
            ? (int) Carbon::today()->diffInDays($this->deposit_deadline->copy()->startOfDay(), false)
            : null;
    }

    /** Libellé court : « CHR-DR — Acquisition de matériels… ». */
    public function shortLabel(): string
    {
        $acronym = $this->authority?->acronym ?: $this->authority?->name;

        return trim(($acronym ? $acronym.' — ' : '').mb_strimwidth($this->title, 0, 90, '…'));
    }
}

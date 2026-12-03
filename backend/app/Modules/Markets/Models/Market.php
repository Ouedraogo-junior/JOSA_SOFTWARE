<?php

namespace App\Modules\Markets\Models;

use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Markets\Support\MarketSteps;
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
        'submitted_at', 'submission_place', 'receipt_file_id', 'dispatch_file_id', 'pieces_deadline',
    ];

    protected $casts = [
        'notice_date' => 'date:Y-m-d',
        'deposit_deadline' => 'datetime:Y-m-d H:i',
        'purchased_on' => 'date:Y-m-d',
        'submitted_at' => 'datetime:Y-m-d H:i',
        'pieces_deadline' => 'date:Y-m-d',
        'completed_steps' => 'array',
        'technical_pieces' => 'array',
        'file_price' => 'integer',
        'budget' => 'integer',
        'bond_amount' => 'integer',
        'execution_days' => 'integer',
        'purchase_amount' => 'integer',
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
        $this->status = MarketSteps::status($this->current_step);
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

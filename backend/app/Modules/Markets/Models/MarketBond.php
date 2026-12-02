<?php

namespace App\Modules\Markets\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Settings\Models\Bank;
use App\Modules\Settings\Models\Salutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Caution demandée à une banque (étape 2) ; ses frais deviennent une dépense du marché. */
class MarketBond extends Model
{
    use BelongsToStructure;

    public const STATUSES = ['draft', 'pending', 'granted', 'refused'];

    protected $fillable = [
        'market_id', 'kind', 'bank_id', 'amount', 'deposit_deadline', 'validity', 'salutation_id', 'status',
        'specs_file_id', 'template_file_id', 'notice_file_id', 'file_id', 'expires_on', 'fees',
    ];

    protected $casts = [
        'deposit_deadline' => 'date:Y-m-d',
        'expires_on' => 'date:Y-m-d',
        'amount' => 'integer',
        'fees' => 'integer',
    ];

    protected $hidden = ['structure_id'];

    protected $attributes = ['kind' => 'soumission', 'status' => 'draft'];

    protected static function booted(): void
    {
        static::deleting(fn (MarketBond $bond) => app(ExpenseRecorder::class)->detach($bond));
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function salutation(): BelongsTo
    {
        return $this->belongsTo(Salutation::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function specsFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'specs_file_id');
    }

    public function templateFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'template_file_id');
    }

    public function noticeFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'notice_file_id');
    }
}

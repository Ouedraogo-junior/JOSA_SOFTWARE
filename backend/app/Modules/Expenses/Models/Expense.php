<?php

namespace App\Modules\Expenses\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Settings\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Expense extends Model
{
    use BelongsToStructure;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING, self::APPROVED, self::PAID, self::REJECTED];

    /** Modes de paiement (libellés affichés par l'interface). */
    public const PAYMENT_METHODS = ['especes', 'cheque', 'virement', 'mobile_money', 'debit_compte'];

    protected $fillable = [
        'expense_category_id', 'subject_type', 'subject_id', 'source_type', 'source_id',
        'spent_on', 'label', 'beneficiary', 'amount', 'status', 'is_auto', 'file_id', 'requested_by',
        'validated_by', 'validated_at', 'rejection_reason',
        'paid_on', 'payment_method', 'payment_reference', 'payment_file_id', 'paid_by',
    ];

    protected $casts = [
        'spent_on' => 'date:Y-m-d',
        'paid_on' => 'date:Y-m-d',
        'validated_at' => 'datetime',
        'amount' => 'integer',
        'is_auto' => 'boolean',
    ];

    protected $hidden = ['structure_id'];

    protected $attributes = ['status' => self::PENDING];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function paymentFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'payment_file_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** Dépense comptée dans les totaux (une dépense rejetée ne coûte rien). */
    public function counts(): bool
    {
        return $this->status !== self::REJECTED;
    }
}

<?php

namespace App\Modules\Orders\Models;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paiement reçu du client : compté après validation par l'administrateur. */
/* Sans structure_id : toute requête directe passe par whereHas('order') (filtre de la structure active). */
class OrderReceipt extends Model
{
    public const MODES = ['Virement', 'Chèque', 'Espèces', 'Mobile money'];

    protected $fillable = ['received_on', 'amount', 'mode', 'reference', 'file_id', 'validated_at', 'validated_by', 'created_by'];

    protected $casts = ['received_on' => 'date:Y-m-d', 'amount' => 'integer', 'validated_at' => 'datetime'];

    protected $hidden = ['order_id'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function isValidated(): bool
    {
        return $this->validated_at !== null;
    }
}

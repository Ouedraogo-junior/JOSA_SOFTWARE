<?php

namespace App\Modules\Markets\Models;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Encaissement reçu de l'autorité (paiement ou restitution de la retenue de garantie). */
/* Sans structure_id : toute requête directe passe par whereHas('market') (filtre de la structure active). */
class MarketReceipt extends Model
{
    public const KINDS = ['paiement', 'retenue'];

    public const MODES = ['Virement', 'Chèque', 'Espèces', 'Mobile money'];

    protected $fillable = ['kind', 'received_on', 'amount', 'mode', 'reference', 'file_id', 'validated_at', 'validated_by', 'created_by'];

    protected $casts = ['received_on' => 'date:Y-m-d', 'amount' => 'integer', 'validated_at' => 'datetime'];

    protected $hidden = ['market_id'];

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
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

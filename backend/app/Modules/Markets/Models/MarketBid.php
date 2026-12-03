<?php

namespace App\Modules\Markets\Models;

use App\Modules\Catalog\Models\Competitor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Offre lue à l'ouverture des plis (un soumissionnaire, un lot). */
class MarketBid extends Model
{
    protected $fillable = ['market_lot_id', 'competitor_id', 'is_self', 'amount_read', 'amount_corrected', 'observations', 'position'];

    protected $casts = ['is_self' => 'boolean', 'amount_read' => 'integer', 'amount_corrected' => 'integer'];

    protected $hidden = ['market_id'];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(MarketLot::class, 'market_lot_id');
    }

    /** Montant retenu pour le classement : le corrigé s'il existe, sinon le lu. */
    public function effective(): ?int
    {
        return $this->amount_corrected ?? $this->amount_read;
    }
}

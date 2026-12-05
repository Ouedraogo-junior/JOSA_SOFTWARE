<?php

namespace App\Modules\Markets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lot d'un marché ; la structure est celle du marché (toujours lu à travers lui). */
class MarketLot extends Model
{
    protected $fillable = ['position', 'name', 'result'];

    protected $hidden = ['market_id'];

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MarketItem::class)->orderBy('position')->orderBy('id');
    }

    /** Montant HTVA après ajustement des quantités et des prix (étape 6). */
    public function awardedHt(): int
    {
        return (int) $this->items->sum(fn (MarketItem $i) => $i->awardedTotal());
    }

    public function totalHt(): int
    {
        return (int) $this->items->sum(fn (MarketItem $i) => $i->totalHt());
    }
}

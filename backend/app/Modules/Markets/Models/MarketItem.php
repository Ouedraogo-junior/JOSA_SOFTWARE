<?php

namespace App\Modules\Markets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketItem extends Model
{
    protected $fillable = [
        'position', 'product_id', 'designation', 'origin', 'unit', 'quantity', 'unit_price', 'awarded_quantity', 'awarded_unit_price',
        'delivery_time', 'delivery_earliest', 'delivery_latest', 'delivery_place', 'requested_spec', 'proposed_spec',
    ];

    protected $casts = ['quantity' => 'float', 'unit_price' => 'integer', 'awarded_quantity' => 'float', 'awarded_unit_price' => 'integer'];

    protected $hidden = ['market_lot_id'];

    public function lot(): BelongsTo
    {
        return $this->belongsTo(MarketLot::class, 'market_lot_id');
    }

    /** Quantité et prix après attribution (ceux de l'offre s'ils n'ont pas été ajustés). */
    public function awardedQuantity(): float
    {
        return $this->awarded_quantity ?? $this->quantity;
    }

    public function awardedUnitPrice(): int
    {
        return $this->awarded_unit_price ?? $this->unit_price;
    }

    public function awardedTotal(): int
    {
        return (int) round($this->awardedQuantity() * $this->awardedUnitPrice());
    }

    /** Prix total HTVA de la ligne, arrondi au franc. */
    public function totalHt(): int
    {
        return (int) round($this->quantity * $this->unit_price);
    }
}

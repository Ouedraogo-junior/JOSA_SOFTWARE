<?php

namespace App\Modules\Markets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketDeliveryLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['market_item_id', 'quantity'];

    protected $casts = ['quantity' => 'float'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(MarketItem::class, 'market_item_id');
    }
}

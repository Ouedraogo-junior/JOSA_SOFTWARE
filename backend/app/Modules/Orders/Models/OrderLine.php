<?php

namespace App\Modules\Orders\Models;

use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'position', 'designation', 'brand', 'unit', 'delivery_time', 'quantity', 'unit_price'];

    protected $casts = ['quantity' => 'float', 'unit_price' => 'integer'];

    protected $hidden = ['order_id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function total(): int
    {
        return (int) round($this->quantity * $this->unit_price);
    }

    /** Désignation imprimée : « Savon liquide — marque JOSA ». */
    public function printedName(): string
    {
        return $this->designation.($this->brand ? ' — marque '.$this->brand : '');
    }
}

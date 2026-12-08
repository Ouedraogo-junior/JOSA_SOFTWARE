<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDeliveryLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_line_id', 'quantity'];

    protected $casts = ['quantity' => 'float'];
}

<?php

namespace App\Modules\Markets\Models;

use Illuminate\Database\Eloquent\Model;

/** Pièce administrative à fournir à l'autorité après la soumission. */
class MarketAdminPiece extends Model
{
    protected $fillable = ['admin_piece_type_id', 'provided_at'];

    protected $casts = ['provided_at' => 'date:Y-m-d'];

    protected $hidden = ['market_id'];
}

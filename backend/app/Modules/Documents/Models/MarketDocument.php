<?php

namespace App\Modules\Documents\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

/** Lettre modifiée pour un marché ; les champs {{…}} y restent pour suivre les données du marché. */
class MarketDocument extends Model
{
    use BelongsToStructure;

    protected $fillable = ['market_id', 'type', 'scope_id', 'document_template_id', 'body', 'updated_by'];

    protected $hidden = ['structure_id'];
}

<?php

namespace App\Modules\Markets\Models;

use App\Modules\Core\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce administrative à transmettre à l'autorité (étape « Dossier administratif ») : incluse ou non, exemplaires, fichier propre au marché. */
class MarketAdminPiece extends Model
{
    protected $fillable = ['admin_piece_type_id', 'included', 'copies', 'file_id', 'provided_at'];

    protected $casts = ['provided_at' => 'date:Y-m-d', 'included' => 'boolean', 'copies' => 'integer'];

    protected $attributes = ['included' => true, 'copies' => 1];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    protected $hidden = ['market_id'];
}

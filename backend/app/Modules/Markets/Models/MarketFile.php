<?php

namespace App\Modules\Markets\Models;

use App\Modules\Core\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce jointe d'un marché (ex. pièces scannées de l'offre technique). */
class MarketFile extends Model
{
    protected $fillable = ['step', 'file_id', 'label'];

    protected $hidden = ['market_id'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}

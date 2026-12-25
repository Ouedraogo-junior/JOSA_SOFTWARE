<?php

namespace App\Modules\Documents\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Document fourni par l'utilisateur à la place du document généré (lettre de soumission, pièce technique…). */
class MarketDocumentFile extends Model
{
    use BelongsToStructure;

    protected $fillable = ['market_id', 'type', 'scope_id', 'file_id', 'updated_by'];

    protected $hidden = ['structure_id'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}

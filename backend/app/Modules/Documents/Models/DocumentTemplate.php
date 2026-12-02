<?php

namespace App\Modules\Documents\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Settings\Models\ProcedureType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modèle de lettre : texte HTML avec des champs {{…}} remplacés à la génération. */
class DocumentTemplate extends Model
{
    use BelongsToStructure;

    protected $fillable = ['type', 'name', 'procedure_type_id', 'body', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    protected $hidden = ['structure_id'];

    public function procedureType(): BelongsTo
    {
        return $this->belongsTo(ProcedureType::class);
    }
}

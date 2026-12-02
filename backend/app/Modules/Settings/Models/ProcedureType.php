<?php

namespace App\Modules\Settings\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class ProcedureType extends Model
{
    use BelongsToStructure;

    protected $table = 'procedure_types';

    protected $fillable = ['name', 'active'];

    protected $casts = ['active' => 'boolean'];

    protected $hidden = ['structure_id'];
}

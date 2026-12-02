<?php

namespace App\Modules\Settings\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class AdminPieceType extends Model
{
    use BelongsToStructure;

    protected $fillable = ['code', 'name', 'validity_days', 'default_cost', 'position', 'active'];

    protected $casts = [
        'active' => 'boolean',
        'validity_days' => 'integer',
        'default_cost' => 'integer',
        'position' => 'integer',
    ];

    protected $hidden = ['structure_id'];
}

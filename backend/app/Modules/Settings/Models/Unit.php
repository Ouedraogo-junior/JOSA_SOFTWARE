<?php

namespace App\Modules\Settings\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use BelongsToStructure;

    protected $table = 'units';

    protected $fillable = ['name', 'active'];

    protected $casts = ['active' => 'boolean'];

    protected $hidden = ['structure_id'];
}

<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class Competitor extends Model
{
    use BelongsToStructure;

    protected $table = 'competitors';

    protected $fillable = ['name', 'active'];

    protected $casts = ['active' => 'boolean'];

    protected $hidden = ['structure_id'];
}

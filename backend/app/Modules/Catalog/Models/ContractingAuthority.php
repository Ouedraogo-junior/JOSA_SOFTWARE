<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class ContractingAuthority extends Model
{
    use BelongsToStructure;

    protected $table = 'contracting_authorities';

    protected $fillable = ['name', 'acronym', 'address', 'city', 'phone', 'active'];

    protected $casts = ['active' => 'boolean'];

    protected $hidden = ['structure_id'];
}

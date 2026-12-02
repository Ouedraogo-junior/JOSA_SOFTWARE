<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use BelongsToStructure;

    protected $table = 'clients';

    protected $fillable = ['type', 'name', 'contact_name', 'phone', 'email', 'address', 'ifu', 'rccm', 'active'];

    protected $casts = ['active' => 'boolean'];

    protected $hidden = ['structure_id'];
}

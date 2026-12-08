<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use BelongsToStructure;

    protected $table = 'products';

    protected $fillable = ['designation', 'brand', 'category', 'unit', 'packaging', 'origin_country', 'reference_price', 'proposed_spec', 'usual_supplier', 'active'];

    protected $casts = ['active' => 'boolean', 'reference_price' => 'integer'];

    protected $hidden = ['structure_id'];
}

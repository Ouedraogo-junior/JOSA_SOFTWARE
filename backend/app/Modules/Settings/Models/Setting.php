<?php

namespace App\Modules\Settings\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use BelongsToStructure;

    protected $fillable = ['group', 'value'];

    protected $casts = ['value' => 'array'];
}

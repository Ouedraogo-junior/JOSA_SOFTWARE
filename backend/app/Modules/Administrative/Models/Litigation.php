<?php

namespace App\Modules\Administrative\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class Litigation extends Model
{
    use BelongsToStructure;

    protected $fillable = ['opponent', 'cause', 'amount', 'started_on', 'closed'];

    protected $casts = ['amount' => 'integer', 'started_on' => 'date:Y-m-d', 'closed' => 'boolean'];

    protected $hidden = ['structure_id'];
}

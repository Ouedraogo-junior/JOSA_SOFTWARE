<?php

namespace App\Modules\Settings\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    use BelongsToStructure;

    protected $fillable = ['name', 'code', 'active'];

    protected $casts = ['active' => 'boolean'];

    protected $hidden = ['structure_id'];

    protected $appends = ['is_system'];

    /** Catégorie utilisée par les dépenses automatiques. */
    public function getIsSystemAttribute(): bool
    {
        return $this->code !== null;
    }
}

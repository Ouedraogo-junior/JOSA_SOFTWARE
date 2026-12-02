<?php

namespace App\Modules\Administrative\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffMember extends Model
{
    use BelongsToStructure;

    protected $fillable = [
        'full_name', 'birth_date', 'birth_place', 'position', 'qualification',
        'years_experience', 'hired_at', 'career', 'cv_file_id', 'active',
    ];

    protected $casts = [
        'birth_date' => 'date:Y-m-d',
        'hired_at' => 'date:Y-m-d',
        'years_experience' => 'integer',
        'active' => 'boolean',
    ];

    protected $hidden = ['structure_id'];

    public function cv(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'cv_file_id');
    }
}

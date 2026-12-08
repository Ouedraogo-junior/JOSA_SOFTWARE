<?php

namespace App\Modules\Orders\Models;

use App\Modules\Core\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderDelivery extends Model
{
    protected $fillable = ['number', 'delivered_on', 'place', 'receiver', 'signed_file_id', 'created_by'];

    protected $casts = ['delivered_on' => 'date:Y-m-d'];

    public function lines(): HasMany
    {
        return $this->hasMany(OrderDeliveryLine::class);
    }

    public function signedFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'signed_file_id');
    }
}

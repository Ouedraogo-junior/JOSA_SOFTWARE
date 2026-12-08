<?php

namespace App\Modules\Markets\Models;

use App\Modules\Core\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Une livraison et son bordereau (BL-2026-001) ; les quantités livrées sont par article. */
class MarketDelivery extends Model
{
    protected $fillable = ['number', 'delivered_on', 'place', 'receiver', 'signed_file_id', 'created_by'];

    protected $casts = ['delivered_on' => 'date:Y-m-d'];

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MarketDeliveryLine::class);
    }

    public function signedFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'signed_file_id');
    }
}

<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Accès du support à une structure : ouvert par le Superadmin, fermé par lui ou au bout de HOURS heures. */
class SupportSession extends Model
{
    public const HOURS = 8;

    protected $fillable = ['user_id', 'structure_id', 'reason', 'started_at', 'ended_at'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(Structure::class);
    }

    /** Accès encore ouverts : non fermés et commencés depuis moins de HOURS heures. */
    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('ended_at')->where('started_at', '>', now()->subHours(self::HOURS));
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null && $this->started_at->gt(now()->subHours(self::HOURS));
    }

    /** Fin effective : fermeture, ou expiration automatique. */
    public function endedAt(): ?Carbon
    {
        return $this->ended_at ?? ($this->isOpen() ? null : $this->started_at->copy()->addHours(self::HOURS));
    }
}

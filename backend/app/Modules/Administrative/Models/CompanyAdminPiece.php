<?php

namespace App\Modules\Administrative\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Settings\Models\AdminPieceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class CompanyAdminPiece extends Model
{
    use BelongsToStructure;

    protected $fillable = ['admin_piece_type_id', 'reference', 'issued_at', 'expires_at', 'file_id', 'notes'];

    protected $casts = ['issued_at' => 'date:Y-m-d', 'expires_at' => 'date:Y-m-d'];

    protected $hidden = ['structure_id'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(AdminPieceType::class, 'admin_piece_type_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /**
     * État de la pièce à une date : valide, expire_bientot, expiree ou sans_expiration.
     *
     * @return array{status: string, days_left: ?int}
     */
    public function status(int $warnDays, ?Carbon $today = null): array
    {
        if (! $this->expires_at) {
            return ['status' => 'sans_expiration', 'days_left' => null];
        }

        $today ??= Carbon::today();
        $daysLeft = (int) $today->diffInDays($this->expires_at, false);

        return [
            'status' => match (true) {
                $daysLeft < 0 => 'expiree',
                $daysLeft <= $warnDays => 'expire_bientot',
                default => 'valide',
            },
            'days_left' => $daysLeft,
        ];
    }
}

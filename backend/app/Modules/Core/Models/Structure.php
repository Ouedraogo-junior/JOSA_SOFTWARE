<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Database\Factories\StructureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * Entreprise utilisatrice du logiciel (JOSA AMC, puis d'autres).
 * Porte l'identité, le signataire et l'identité visuelle utilisés dans les documents.
 */
class Structure extends Model
{
    /** @use HasFactory<StructureFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'acronym', 'legal_form', 'rccm', 'ifu', 'bank_account', 'address', 'city', 'phone', 'email',
        'signatory_name', 'signatory_title', 'signatory_birth_date', 'signatory_birth_place', 'signatory_id_number',
        'brand_color', 'accent_color', 'logo_path', 'header_path', 'footer_path', 'signature_path', 'stamp_path',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'signatory_birth_date' => 'date',
            'active' => 'boolean',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    protected static function newFactory(): StructureFactory
    {
        return StructureFactory::new();
    }
}

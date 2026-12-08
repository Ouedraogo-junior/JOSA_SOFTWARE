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
        'active', 'letterhead_mode', 'letterhead_template', 'letterhead_tagline',
    ];

    public const LETTERHEAD_TEMPLATES = ['classique', 'bandeau', 'centre'];

    /** Papier à en-tête utilisé : choisi, sinon les images si elles existent, sinon le modèle généré. */
    public function letterheadMode(): string
    {
        return $this->letterhead_mode ?? ($this->header_path || $this->footer_path ? 'image' : 'generated');
    }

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
        return $this->imageUrl('logo');
    }

    /**
     * Adresse d'une image de la structure (logo, en-tête, pied de page), servie par l'API :
     * relative, elle fonctionne derrière le proxy de développement comme en production, sans « storage:link »
     * ni APP_URL exact ; l'empreinte change avec l'image (cache) et rend l'adresse non devinable.
     */
    public function imageUrl(string $kind): ?string
    {
        $path = $this->{$kind.'_path'};

        return $path ? "/api/branding/{$this->id}/{$kind}/".self::imageVersion($path) : null;
    }

    public static function imageVersion(string $path): string
    {
        return substr(hash_hmac('sha256', $path, (string) config('app.key')), 0, 8);
    }

    protected static function newFactory(): StructureFactory
    {
        return StructureFactory::new();
    }
}

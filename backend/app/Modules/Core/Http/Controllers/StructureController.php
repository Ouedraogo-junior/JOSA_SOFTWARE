<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\SupportSession;
use App\Modules\Core\Support\CurrentStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Fiche de la structure active : identité, signataire, couleurs, logo.
 * Lecture pour tous ; modification par l'administrateur.
 */
class StructureController extends Controller
{
    public function __construct(private CurrentStructure $current) {}

    public function show(): JsonResponse
    {
        return response()->json($this->transform($this->current->get()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'acronym' => ['nullable', 'string', 'max:40'],
            'legal_form' => ['nullable', 'string', 'max:40'],
            'rccm' => ['nullable', 'string', 'max:60'],
            'ifu' => ['nullable', 'string', 'max:40'],
            'bank_account' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_title' => ['nullable', 'string', 'max:255'],
            'signatory_birth_date' => ['nullable', 'date'],
            'signatory_birth_place' => ['nullable', 'string', 'max:255'],
            'signatory_id_number' => ['nullable', 'string', 'max:60'],
            'brand_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'letterhead_mode' => ['sometimes', 'nullable', Rule::in(['generated', 'image'])],
            'letterhead_template' => ['sometimes', Rule::in(Structure::LETTERHEAD_TEMPLATES)],
            'letterhead_tagline' => ['sometimes', 'nullable', 'string', 'max:600'],
        ], [
            'brand_color.regex' => 'Couleur au format #RRGGBB.',
            'accent_color.regex' => 'Couleur au format #RRGGBB.',
        ], [
            'name' => 'nom', 'email' => 'adresse e-mail', 'signatory_birth_date' => 'date de naissance',
        ]);

        $structure = $this->current->get();
        $structure->update($data);

        return response()->json($this->transform($structure->fresh()));
    }

    /** Images publiques (affichées dans l'interface) ; signature et cachet restent sur le disque privé. */
    private const PUBLIC_IMAGES = ['logo', 'header', 'footer'];

    private function column(string $kind): string
    {
        return match ($kind) {
            'logo' => 'logo_path',
            'header' => 'header_path',     // bandeau d'en-tête des documents
            'footer' => 'footer_path',     // bandeau de pied de page des documents
            'signature' => 'signature_path',
            'stamp' => 'stamp_path',
            default => abort(404),
        };
    }

    /** Affiche une image de la structure aux membres (signature et cachet compris, pour les documents). */
    public function image(string $kind)
    {
        $structure = $this->current->get();
        $path = $structure->{$this->column($kind)};
        $disk = in_array($kind, self::PUBLIC_IMAGES, true) ? 'public' : 'local';
        abort_unless($path && Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    /** Logo, en-tête ou pied de page, sans connexion : l'empreinte doit correspondre au fichier actuel. */
    public function branding(string $structure, string $kind, string $version)
    {
        $s = Structure::findOrFail($structure);
        $path = $s->{$kind.'_path'};
        abort_unless($path && hash_equals(Structure::imageVersion($path), $version) && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** Accès du support FasoDev à cette structure (transparence pour l'administrateur). */
    public function supportSessions(): JsonResponse
    {
        return response()->json(['data' => SupportSession::with('user:id,name')->where('structure_id', $this->current->id())
            ->latest('started_at')->limit(50)->get()->map(fn (SupportSession $s) => [
                'id' => $s->id, 'user' => $s->user->name, 'reason' => $s->reason, 'started_at' => $s->started_at->toIso8601String(),
                'ended_at' => $s->endedAt()?->toIso8601String(), 'open' => $s->isOpen(),
            ])->values()]);
    }

    /** Retire une image de la structure. */
    public function deleteImage(string $kind): JsonResponse
    {
        $structure = $this->current->get();
        $column = $this->column($kind);
        if ($structure->{$column}) {
            Storage::disk(in_array($kind, self::PUBLIC_IMAGES, true) ? 'public' : 'local')->delete($structure->{$column});
            $structure->update([$column => null]);
            if (in_array($kind, ['header', 'footer'], true) && ! $structure->header_path && ! $structure->footer_path) {
                $structure->update(['letterhead_mode' => null]);
            }
        }

        return response()->json($this->transform($structure->fresh()));
    }

    /** Images de la structure : logo, en-tête, pied de page, signature ou cachet (PNG ou JPG). */
    public function uploadImage(Request $request, string $kind): JsonResponse
    {
        $column = $this->column($kind);

        $request->validate(
            ['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:6144']],
            ['image.required' => 'Choisissez une image.', 'image.image' => 'Le fichier doit être une image (PNG ou JPG).', 'image.max' => "L'image ne doit pas dépasser 6 Mo."],
        );

        $structure = $this->current->get();
        // Logo, en-tête et pied de page s'affichent dans l'interface (disque public) ; signature et cachet restent privés.
        $disk = in_array($kind, self::PUBLIC_IMAGES, true) ? 'public' : 'local';

        if ($structure->{$column}) {
            Storage::disk($disk)->delete($structure->{$column});
        }

        $structure->update([
            $column => $request->file('image')->store('structures/'.$structure->id.'/branding', $disk),
            // Un en-tête ou un pied de page importé devient le papier à en-tête utilisé.
            ...(in_array($kind, ['header', 'footer'], true) ? ['letterhead_mode' => 'image'] : []),
        ]);

        return response()->json($this->transform($structure->fresh()));
    }

    private function transform(Structure $s): array
    {
        return $s->only([
            'id', 'name', 'acronym', 'legal_form', 'rccm', 'ifu', 'bank_account', 'address', 'city', 'phone', 'email',
            'signatory_name', 'signatory_title', 'signatory_birth_place', 'signatory_id_number',
            'brand_color', 'accent_color', 'letterhead_template', 'letterhead_tagline',
        ]) + [
            'letterhead_mode' => $s->letterheadMode(),
            'signatory_birth_date' => $s->signatory_birth_date?->toDateString(),
            'logo_url' => $s->logoUrl(),
            'has_signature' => (bool) $s->signature_path,
            'has_stamp' => (bool) $s->stamp_path,
            'header_url' => $s->imageUrl('header'),
            'footer_url' => $s->imageUrl('footer'),
            // Signature et cachet : servis aux membres connectés seulement.
            'signature_url' => $s->signature_path ? '/api/structure/images/signature?structure='.$s->id.'&v='.substr(md5($s->signature_path), 0, 8) : null,
            'stamp_url' => $s->stamp_path ? '/api/structure/images/stamp?structure='.$s->id.'&v='.substr(md5($s->stamp_path), 0, 8) : null,
            'role' => $this->current->role()->value,
        ];
    }
}

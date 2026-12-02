<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Support\CurrentStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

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
            'name' => ['required', 'string', 'max:255'],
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

    /** Images de la structure : logo, signature ou cachet (PNG ou JPG). */
    public function uploadImage(Request $request, string $kind): JsonResponse
    {
        $column = match ($kind) {
            'logo' => 'logo_path',
            'signature' => 'signature_path',
            'stamp' => 'stamp_path',
            default => abort(404),
        };

        $request->validate(
            ['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096']],
            ['image.required' => 'Choisissez une image.', 'image.image' => 'Le fichier doit être une image (PNG ou JPG).', 'image.max' => "L'image ne doit pas dépasser 4 Mo."],
        );

        $structure = $this->current->get();
        // Le logo s'affiche dans l'interface (disque public) ; signature et cachet restent privés.
        $disk = $kind === 'logo' ? 'public' : 'local';

        if ($structure->{$column}) {
            Storage::disk($disk)->delete($structure->{$column});
        }

        $structure->update([
            $column => $request->file('image')->store('structures/'.$structure->id.'/branding', $disk),
        ]);

        return response()->json($this->transform($structure->fresh()));
    }

    private function transform(Structure $s): array
    {
        return $s->only([
            'id', 'name', 'acronym', 'legal_form', 'rccm', 'ifu', 'bank_account', 'address', 'city', 'phone', 'email',
            'signatory_name', 'signatory_title', 'signatory_birth_place', 'signatory_id_number',
            'brand_color', 'accent_color',
        ]) + [
            'signatory_birth_date' => $s->signatory_birth_date?->toDateString(),
            'logo_url' => $s->logoUrl(),
            'has_signature' => (bool) $s->signature_path,
            'has_stamp' => (bool) $s->stamp_path,
            'role' => $this->current->role()->value,
        ];
    }
}

<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\StoredFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileController extends Controller
{
    /** Types acceptés : documents scannés, photos prises au téléphone, fichiers bureautiques. */
    public const MIMES = 'pdf,jpg,jpeg,png,webp,heic,doc,docx,xls,xlsx';

    public const MAX_KB = 15360; // 15 Mo

    public function store(Request $request): JsonResponse
    {
        $request->validate(
            ['file' => ['required', 'file', 'mimes:'.self::MIMES, 'max:'.self::MAX_KB]],
            [
                'file.required' => 'Choisissez un fichier.',
                'file.mimes' => 'Format accepté : PDF, image (JPG, PNG), Word ou Excel.',
                'file.max' => 'Le fichier ne doit pas dépasser 15 Mo.',
                'file.uploaded' => "Le fichier n'a pas pu être envoyé. Réessayez.",
            ],
        );

        $file = StoredFile::store($request->file('file'), $request->user()->id);

        return response()->json($file, 201);
    }

    /** Téléchargement contrôlé : un fichier d'une autre structure est introuvable. */
    public function show(Request $request, string $id): StreamedResponse
    {
        $file = StoredFile::findOrFail($id);
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404, 'Fichier introuvable.');

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return Storage::disk($file->disk)->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=0',
        ], $disposition);
    }
}

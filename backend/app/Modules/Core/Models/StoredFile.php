<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Concerns\BelongsToStructure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Fichier joint, rangé par structure sur le disque privé. */
class StoredFile extends Model
{
    use BelongsToStructure;

    protected $table = 'files';

    protected $fillable = ['disk', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    protected $hidden = ['disk', 'path', 'structure_id'];

    protected $appends = ['url'];

    /** Enregistre un fichier téléversé dans le dossier de la structure active. */
    public static function store(UploadedFile $upload, ?int $userId = null): self
    {
        $file = new self([
            'disk' => 'local',
            'original_name' => $upload->getClientOriginalName(),
            'mime' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'uploaded_by' => $userId,
            'path' => '',
        ]);
        $file->save(); // remplit structure_id

        $file->path = $upload->store('structures/'.$file->structure_id.'/files/'.now()->format('Y/m'), 'local');
        $file->save();

        return $file;
    }

    /** Lien de téléchargement ; le paramètre structure permet l'ouverture dans un nouvel onglet. */
    public function getUrlAttribute(): string
    {
        return '/api/files/'.$this->id.'?structure='.$this->structure_id;
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $f) => $f->path && Storage::disk($f->disk)->delete($f->path));
    }
}

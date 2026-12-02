<?php

namespace App\Modules\Documents\Services;

use App\Modules\Core\Models\Structure;
use App\Modules\Documents\Support\DocumentCatalog;
use Illuminate\Support\Facades\DB;

/** Modèles de lettres de départ d'une structure (repris des documents du client). */
class TemplateDefaults
{
    public static function provision(Structure|int $structure): void
    {
        $sid = $structure instanceof Structure ? $structure->id : $structure;
        $now = now();
        foreach (DocumentCatalog::LETTERS as $type => $name) {
            if (DB::table('document_templates')->where('structure_id', $sid)->where('type', $type)->exists()) {
                continue;
            }
            DB::table('document_templates')->insert([
                'structure_id' => $sid, 'type' => $type,
                'name' => $type === 'soumission' ? 'Lettre de soumission — modèle ARCOP (demande de prix)' : $name,
                'body' => DocumentCatalog::defaultBody($type), 'is_default' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}

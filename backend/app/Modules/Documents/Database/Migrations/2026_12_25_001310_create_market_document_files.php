<?php

use App\Modules\Documents\Services\TemplateDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Document fourni par l'utilisateur à la place du document généré (lettre de soumission, pièces techniques…). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_document_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->unsignedBigInteger('scope_id')->nullable();   // lot ou employé
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['market_id', 'type', 'scope_id']);
        });

        // Nouveau modèle de lettre (bordereau d'envoi) pour les structures existantes.
        foreach (DB::table('structures')->pluck('id') as $sid) {
            TemplateDefaults::provision((int) $sid);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('market_document_files');
    }
};

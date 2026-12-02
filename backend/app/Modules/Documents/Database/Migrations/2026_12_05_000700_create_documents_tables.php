<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modèles de lettres (texte avec des champs {{…}}), propres à chaque structure.
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);                         // caution, soumission, procuration…
            $table->string('name');
            $table->foreignId('procedure_type_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('body');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['structure_id', 'type']);
        });

        // Lettre modifiée pour un marché (et un lot ou un employé le cas échéant) ; les champs restent {{…}}.
        Schema::create('market_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->unsignedBigInteger('scope_id')->nullable();   // lot ou employé
            $table->foreignId('document_template_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('body');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['market_id', 'type', 'scope_id']);
        });

        // Liste des fournitures et calendrier de livraison : délais au plus tôt / au plus tard (le délai offert existe déjà).
        Schema::table('market_items', function (Blueprint $table) {
            $table->string('delivery_earliest', 150)->nullable()->after('delivery_time');
            $table->string('delivery_latest', 150)->nullable()->after('delivery_earliest');
        });
    }

    public function down(): void
    {
        Schema::table('market_items', fn (Blueprint $t) => $t->dropColumn(['delivery_earliest', 'delivery_latest']));
        Schema::dropIfExists('market_documents');
        Schema::dropIfExists('document_templates');
    }
};

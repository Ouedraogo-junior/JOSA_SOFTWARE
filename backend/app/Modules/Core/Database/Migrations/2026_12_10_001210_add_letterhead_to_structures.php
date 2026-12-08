<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Papier à en-tête : généré (modèle + informations de la structure) ou images (papier existant importé).
        Schema::table('structures', function (Blueprint $table) {
            $table->string('letterhead_mode', 10)->nullable()->after('footer_path');      // generated | image ; vide : selon les images
            $table->string('letterhead_template', 12)->default('classique')->after('letterhead_mode');
            $table->text('letterhead_tagline')->nullable()->after('letterhead_template'); // activités, une par ligne
        });
    }

    public function down(): void
    {
        Schema::table('structures', fn (Blueprint $table) => $table->dropColumn(['letterhead_mode', 'letterhead_template', 'letterhead_tagline']));
    }
};

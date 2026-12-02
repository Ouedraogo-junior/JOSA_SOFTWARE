<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paramètres par groupe (taux, numérotation, documents, alertes), en JSON.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('group', 40);
            $table->json('value');
            $table->timestamps();
            $table->unique(['structure_id', 'group']);
        });

        // Listes simples : un nom, actif ou non.
        foreach (['banks', 'units', 'procedure_types'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
                $table->string('name', 150);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->unique(['structure_id', 'name']);
            });
        }

        // Catégories de dépenses. Celles qui ont un code sont utilisées par les
        // dépenses créées automatiquement : elles ne peuvent pas être supprimées.
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 40)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['structure_id', 'name']);
            $table->unique(['structure_id', 'code']);
        });

        // Types de pièces administratives exigées au dépôt (ASF, ASC, AJE…).
        Schema::create('admin_piece_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name', 200);
            $table->unsignedSmallInteger('validity_days')->nullable(); // null = sans expiration
            $table->unsignedBigInteger('default_cost')->default(0);   // FCFA
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['structure_id', 'code']);
        });
    }

    public function down(): void
    {
        foreach (['admin_piece_types', 'expense_categories', 'procedure_types', 'units', 'banks', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

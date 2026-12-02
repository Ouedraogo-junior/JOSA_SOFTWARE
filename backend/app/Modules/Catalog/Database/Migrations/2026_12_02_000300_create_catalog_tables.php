<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Produits vendus : décrits une fois, choisis ensuite dans les marchés.
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('designation');
            $table->string('category', 80)->nullable();
            $table->string('unit', 60)->nullable();          // unité de vente
            $table->string('packaging', 120)->nullable();    // conditionnement : carton de 12…
            $table->string('origin_country', 80)->nullable();
            $table->unsignedBigInteger('reference_price')->nullable(); // FCFA HTVA
            $table->text('proposed_spec')->nullable();       // spécifications techniques proposées
            $table->string('usual_supplier')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['structure_id', 'designation']);
        });

        // Autorités contractantes (marchés publics).
        Schema::create('contracting_authorities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('acronym', 60)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('phone', 80)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['structure_id', 'name']);
        });

        // Clients des marchés privés. IFU et RCCM obligatoires pour une entreprise.
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('entreprise'); // entreprise | particulier
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('phone', 80)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('ifu', 40)->nullable();
            $table->string('rccm', 60)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['structure_id', 'name']);
        });

        // Entreprises concurrentes rencontrées aux ouvertures de plis.
        Schema::create('competitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['structure_id', 'name']);
        });
    }

    public function down(): void
    {
        foreach (['competitors', 'clients', 'contracting_authorities', 'products'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

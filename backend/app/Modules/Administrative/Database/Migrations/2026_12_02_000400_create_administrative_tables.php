<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Personnel proposé dans les offres techniques (tableau du personnel, CV).
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 120)->nullable();
            $table->string('position', 150)->nullable();
            $table->string('qualification')->nullable();
            $table->unsignedTinyInteger('years_experience')->nullable();
            $table->date('hired_at')->nullable();
            $table->text('career')->nullable(); // parcours professionnel
            $table->foreignId('cv_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // Litiges en cours (renseignements sur la qualification).
        Schema::create('litigations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('opponent');
            $table->text('cause')->nullable();
            $table->unsignedBigInteger('amount')->nullable(); // FCFA
            $table->date('started_on')->nullable();
            $table->boolean('closed')->default(false);
            $table->timestamps();
        });

        // Pièces administratives obtenues par la structure, avec leur date d'expiration.
        Schema::create('company_admin_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_piece_type_id')->constrained()->restrictOnDelete();
            $table->string('reference', 120)->nullable();
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['structure_id', 'admin_piece_type_id', 'expires_at'], 'cap_structure_type_expiry_idx');
        });
    }

    public function down(): void
    {
        foreach (['company_admin_pieces', 'litigations', 'staff_members'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

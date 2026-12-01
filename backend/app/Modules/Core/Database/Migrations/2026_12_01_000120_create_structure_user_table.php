<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rattachement d'un utilisateur à une structure, avec son rôle dans celle-ci.
        Schema::create('structure_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('agent'); // admin | agent
            $table->timestamps();

            $table->unique(['structure_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('structure_user');
    }
};

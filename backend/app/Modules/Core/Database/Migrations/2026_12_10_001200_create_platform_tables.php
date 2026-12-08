<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mot de passe provisoire (créé ou réinitialisé par le Superadmin) : à changer à la connexion.
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false)->after('active');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
        });

        // « Entrer dans une structure » : accès du support FasoDev, limité dans le temps et visible par la structure.
        Schema::create('support_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 500);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['structure_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_sessions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['must_change_password', 'last_login_at']));
    }
};

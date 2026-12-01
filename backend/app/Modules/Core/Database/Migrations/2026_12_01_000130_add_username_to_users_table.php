<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Connexion par pseudo : plus simple que l'e-mail pour les utilisateurs
     * peu familiers du numérique. L'e-mail devient facultatif.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Pseudo stocké en minuscules, unique sur toute la plateforme.
            $table->string('username', 50)->nullable()->unique()->after('name');
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
            $table->string('email')->nullable(false)->change();
        });
    }
};

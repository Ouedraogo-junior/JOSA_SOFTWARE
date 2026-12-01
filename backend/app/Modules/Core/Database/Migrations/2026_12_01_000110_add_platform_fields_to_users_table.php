<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 40)->nullable()->after('email');
            // Administrateur de la plateforme (FasoDev) : crée et configure les structures.
            $table->boolean('is_platform_admin')->default(false)->after('password');
            $table->boolean('active')->default(true)->after('is_platform_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'is_platform_admin', 'active']);
        });
    }
};

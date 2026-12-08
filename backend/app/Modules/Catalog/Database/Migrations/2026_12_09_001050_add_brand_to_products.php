<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Marque du produit (fabricant, ou JOSA pour une marque propre) : imprimée après la désignation.
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('brand', 120)->nullable()->after('designation');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('brand'));
    }
};

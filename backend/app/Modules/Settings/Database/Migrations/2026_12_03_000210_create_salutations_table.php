<?php

use App\Modules\Settings\Services\StructureDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Formules d'appel des lettres (« Monsieur le Directeur »…), comme dans la maquette.
        Schema::create('salutations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['structure_id', 'name']);
        });

        // Les structures déjà créées reçoivent aussi la liste de départ.
        $now = now();
        foreach (DB::table('structures')->pluck('id') as $sid) {
            DB::table('salutations')->insert(array_map(
                fn ($name) => ['structure_id' => $sid, 'name' => $name, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
                StructureDefaults::SALUTATIONS,
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salutations');
    }
};

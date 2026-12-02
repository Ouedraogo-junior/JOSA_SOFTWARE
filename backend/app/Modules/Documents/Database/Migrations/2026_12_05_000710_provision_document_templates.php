<?php

use App\Modules\Documents\Services\TemplateDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Les structures déjà créées reçoivent les modèles de départ.
    public function up(): void
    {
        foreach (DB::table('structures')->pluck('id') as $sid) {
            TemplateDefaults::provision((int) $sid);
        }
    }

    public function down(): void {}
};

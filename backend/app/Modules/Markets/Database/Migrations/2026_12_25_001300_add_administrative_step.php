<?php

use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape « Dossier administratif » (après la soumission) : pièces à transmettre, nombre d'exemplaires,
 * fichier propre au marché, destinataire du bordereau d'envoi ; pièces du dossier de paiement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('markets', function (Blueprint $table) {
            $table->string('dispatch_recipient', 255)->nullable()->after('dispatch_file_id');
            $table->foreignId('dispatch_salutation_id')->nullable()->after('dispatch_recipient')->constrained('salutations')->nullOnDelete();
        });

        Schema::table('market_admin_pieces', function (Blueprint $table) {
            $table->boolean('included')->default(true)->after('admin_piece_type_id');
            $table->unsignedTinyInteger('copies')->default(1)->after('included');
            $table->foreignId('file_id')->nullable()->after('copies')->constrained('files')->nullOnDelete();
        });

        // Marchés existants : l'étape s'insère après la soumission. Pour ceux qui sont allés plus loin,
        // elle est considérée comme faite ; l'étape en cours est recalculée (le statut ne change pas).
        $after = array_slice(MarketSteps::keys(), MarketSteps::index('administratif') + 1);
        Market::withoutGlobalScopes()->whereNotNull('completed_steps')->each(function (Market $m) use ($after) {
            $done = $m->completed_steps ?? [];
            if (in_array('soumission', $done, true) && array_intersect($after, $done)) {
                $done[] = 'administratif';
            }
            $m->completed_steps = array_values(array_unique($done));
            $m->current_step = MarketSteps::current($m->completed_steps);
            $m->saveQuietly();
        });
    }

    public function down(): void
    {
        Market::withoutGlobalScopes()->whereNotNull('completed_steps')->each(function (Market $m) {
            $m->completed_steps = array_values(array_diff($m->completed_steps ?? [], ['administratif']));
            $m->saveQuietly();
        });

        Schema::table('market_admin_pieces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('file_id');
            $table->dropColumn(['included', 'copies']);
        });
        Schema::table('markets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dispatch_salutation_id');
            $table->dropColumn('dispatch_recipient');
        });
    }
};

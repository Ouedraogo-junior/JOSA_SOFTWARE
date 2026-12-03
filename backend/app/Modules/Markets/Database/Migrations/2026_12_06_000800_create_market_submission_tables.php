<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Étape 5 : dépôt de l'offre.
        Schema::table('markets', function (Blueprint $table) {
            $table->dateTime('submitted_at')->nullable()->after('technical_pieces');
            $table->string('submission_place')->nullable()->after('submitted_at');
            $table->foreignId('receipt_file_id')->nullable()->after('submission_place')->constrained('files')->nullOnDelete();   // accusé de réception
            $table->foreignId('dispatch_file_id')->nullable()->after('receipt_file_id')->constrained('files')->nullOnDelete();   // bordereau d'envoi (préparé par la secrétaire)
            $table->date('pieces_deadline')->nullable()->after('dispatch_file_id');   // délai pour fournir les pièces administratives
        });

        // Ouverture des plis : une offre par soumissionnaire et par lot ; la ligne de la structure est « is_self ».
        Schema::create('market_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_lot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competitor_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_self')->default(false);
            $table->unsignedBigInteger('amount_read')->nullable();
            $table->unsignedBigInteger('amount_corrected')->nullable();
            $table->string('observations', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['competitor_id', 'is_self']);
        });

        // Pièces administratives demandées après la soumission : fournies ou non à l'autorité.
        Schema::create('market_admin_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_piece_type_id')->constrained()->cascadeOnDelete();
            $table->date('provided_at')->nullable();
            $table->timestamps();
            $table->unique(['market_id', 'admin_piece_type_id'], 'map_market_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_admin_pieces');
        Schema::dropIfExists('market_bids');
        Schema::table('markets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_file_id');
            $table->dropConstrainedForeignId('dispatch_file_id');
            $table->dropColumn(['submitted_at', 'submission_place', 'pieces_deadline']);
        });
    }
};

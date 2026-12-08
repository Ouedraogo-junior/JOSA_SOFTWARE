<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('markets', function (Blueprint $table) {
            // Étape 9 : financement. Prêt ou préfinancement : taux et durée donnent les intérêts (dépense du marché).
            $table->string('funding_origin', 20)->nullable();
            $table->foreignId('funding_bank_id')->nullable()->constrained('banks')->nullOnDelete();
            $table->unsignedBigInteger('funding_amount')->nullable();
            $table->date('funding_on')->nullable();
            $table->foreignId('funding_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->decimal('funding_rate', 6, 3)->nullable();          // taux annuel, %
            $table->unsignedSmallInteger('funding_months')->nullable(); // durée du prêt
            $table->unsignedBigInteger('funding_fees')->nullable();     // frais de dossier de la banque
            $table->date('funding_repayment_on')->nullable();           // échéance de remboursement

            // Étape 10 : exécution locale ou extérieure, réceptions, facture définitive.
            $table->string('execution_type', 12)->default('locale');
            $table->json('execution_external')->nullable();
            $table->date('technical_reception_on')->nullable();
            $table->date('reception_on')->nullable();
            $table->date('reception_pv_on')->nullable();
            $table->foreignId('reception_pv_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('invoice_number', 40)->nullable();
            $table->date('invoice_date')->nullable();

            // Étape 11 : décompte (pénalités retenues, impôts retenus par l'autorité) et clôture.
            $table->unsignedBigInteger('penalty_amount')->nullable();   // null : montant calculé
            $table->unsignedBigInteger('withheld_taxes')->nullable();
            $table->timestamp('closed_at')->nullable();
        });

        // Livraisons (partielles possibles) : un bordereau numéroté par livraison.
        Schema::create('market_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->date('delivered_on');
            $table->string('place')->nullable();
            $table->string('receiver')->nullable();
            $table->foreignId('signed_file_id')->nullable()->constrained('files')->nullOnDelete();   // copie signée par le réceptionnaire
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('market_delivery_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->unique(['market_delivery_id', 'market_item_id'], 'mdl_delivery_item_unique');
        });

        // Encaissements : paiements de l'autorité et restitution de la retenue de garantie, validés par l'administrateur.
        Schema::create('market_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12)->default('paiement');   // paiement | retenue
            $table->date('received_on');
            $table->unsignedBigInteger('amount');
            $table->string('mode', 30);
            $table->string('reference')->nullable();
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_receipts');
        Schema::dropIfExists('market_delivery_lines');
        Schema::dropIfExists('market_deliveries');
        Schema::table('markets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('funding_bank_id');
            $table->dropConstrainedForeignId('funding_file_id');
            $table->dropConstrainedForeignId('reception_pv_file_id');
            $table->dropColumn([
                'funding_origin', 'funding_amount', 'funding_on', 'funding_rate', 'funding_months', 'funding_fees', 'funding_repayment_on',
                'execution_type', 'execution_external', 'technical_reception_on', 'reception_on', 'reception_pv_on',
                'invoice_number', 'invoice_date', 'penalty_amount', 'withheld_taxes', 'closed_at',
            ]);
        });
    }
};

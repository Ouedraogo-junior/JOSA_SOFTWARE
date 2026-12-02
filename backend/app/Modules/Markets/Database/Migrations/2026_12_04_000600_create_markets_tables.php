<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fiche d'un marché public (cahier des charges, section 4.4) et suivi des étapes.
        Schema::create('markets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('title', 500);                                   // intitulé
            $table->foreignId('procedure_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contracting_authority_id')->constrained()->restrictOnDelete();
            $table->string('notice_reference')->nullable();                 // référence de l'avis
            $table->date('notice_date')->nullable();
            $table->string('review')->nullable();                           // Revue des marchés publics : numéro, date, page
            $table->string('funding_source')->nullable();
            $table->unsignedBigInteger('file_price')->nullable();           // prix du dossier
            $table->unsignedBigInteger('budget')->nullable();               // budget prévisionnel
            $table->unsignedBigInteger('bond_amount')->nullable();          // montant de la caution exigée
            $table->unsignedInteger('execution_days')->nullable();
            $table->dateTime('deposit_deadline')->nullable();               // date limite de dépôt
            $table->string('amounts_mode', 4)->default('HTVA');             // HTVA ou TTC
            $table->string('additives')->default('Néant');                  // additifs (lettre de soumission)
            $table->string('discount')->default('NA');                      // rabais

            // Suivi : étapes terminées, étape en cours, statut affiché.
            $table->json('completed_steps')->nullable();
            $table->string('current_step', 30)->default('achat');
            $table->string('status', 30)->default('preparation');

            // Étape 1 : achat du dossier.
            $table->date('purchased_on')->nullable();
            $table->unsignedBigInteger('purchase_amount')->nullable();
            $table->foreignId('purchase_file_id')->nullable()->constrained('files')->nullOnDelete();

            // Étape 4 : pièces de l'offre technique cochées.
            $table->json('technical_pieces')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['structure_id', 'status']);
            $table->index(['structure_id', 'deposit_deadline']);
        });

        Schema::create('market_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('name', 500);
            $table->timestamps();
        });

        // Articles d'un lot : saisis une fois, ils produisent tous les bordereaux, la proforma, la facture…
        Schema::create('market_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_lot_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('designation', 500);
            $table->string('origin')->nullable();
            $table->string('unit', 100)->nullable();
            $table->decimal('quantity', 14, 2)->default(1);
            $table->unsignedBigInteger('unit_price')->default(0);           // HTVA
            $table->string('delivery_time', 150)->nullable();
            $table->string('delivery_place')->nullable();
            $table->text('requested_spec')->nullable();                     // copiée du dossier
            $table->text('proposed_spec')->nullable();
            $table->timestamps();
        });

        // Étape 2 : caution de soumission (d'autres types viendront : bonne exécution, avance).
        Schema::create('market_bonds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30)->default('soumission');
            $table->foreignId('bank_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount')->nullable();
            $table->date('deposit_deadline')->nullable();
            $table->string('validity', 100)->nullable();                    // « 120 jours »
            $table->foreignId('salutation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('draft');                 // draft, pending, granted, refused
            $table->foreignId('specs_file_id')->nullable()->constrained('files')->nullOnDelete();    // données particulières
            $table->foreignId('template_file_id')->nullable()->constrained('files')->nullOnDelete(); // modèle de caution
            $table->foreignId('notice_file_id')->nullable()->constrained('files')->nullOnDelete();   // avis de publication
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();          // caution obtenue
            $table->date('expires_on')->nullable();
            $table->unsignedBigInteger('fees')->nullable();                 // frais de caution → dépense
            $table->timestamps();
            $table->unique(['market_id', 'kind']);
            $table->index(['structure_id', 'status', 'expires_on']);
        });

        // Pièces jointes d'un marché (pièces scannées de l'offre technique…).
        Schema::create('market_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('step', 30);
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_files');
        Schema::dropIfExists('market_bonds');
        Schema::dropIfExists('market_items');
        Schema::dropIfExists('market_lots');
        Schema::dropIfExists('markets');
    }
};

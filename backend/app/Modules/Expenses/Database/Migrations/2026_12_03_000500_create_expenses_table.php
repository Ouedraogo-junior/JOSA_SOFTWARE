<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Dépenses : aucune sortie d'argent sans l'accord de l'administrateur.
         * Circuit : demande (pending) → validation (approved) ou rejet (rejected) → paiement (paid).
         */
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();

            // Marché ou commande concerné ; vide = frais généraux.
            $table->nullableMorphs('subject');
            // Élément qui a créé la dépense automatiquement (pièce administrative, caution…).
            $table->nullableMorphs('source');

            $table->date('spent_on');
            $table->string('label');                       // objet
            $table->string('beneficiary')->nullable();
            $table->unsignedBigInteger('amount');          // FCFA
            $table->string('status', 20)->default('pending');
            $table->boolean('is_auto')->default(false);
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete(); // devis, facture, reçu
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();

            $table->date('paid_on')->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->foreignId('payment_file_id')->nullable()->constrained('files')->nullOnDelete(); // preuve de paiement
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->index(['structure_id', 'status']);
            $table->index(['structure_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Étape 6 : résultat par lot.
        Schema::table('market_lots', function (Blueprint $table) {
            $table->string('result', 20)->nullable()->after('name');   // retenu, non_retenu ; vide = en attente
        });

        // Quantités et prix ajustés après attribution ; l'offre déposée reste intacte.
        Schema::table('market_items', function (Blueprint $table) {
            $table->decimal('awarded_quantity', 14, 2)->nullable()->after('unit_price');
            $table->unsignedBigInteger('awarded_unit_price')->nullable()->after('awarded_quantity');
        });

        Schema::table('markets', function (Blueprint $table) {
            // Étape 6
            $table->text('result_remarks')->nullable();
            $table->text('appeal_arguments')->nullable();              // contestation
            $table->date('appeal_date')->nullable();
            $table->string('appeal_status', 20)->nullable();           // en_cours, accepte, rejete
            $table->foreignId('appeal_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('proforma_number', 40)->nullable();
            $table->date('proforma_date')->nullable();
            // Étape 7
            $table->date('contract_received_on')->nullable();
            $table->date('contract_sent_on')->nullable();
            $table->date('contract_returned_on')->nullable();
            $table->date('service_order_on')->nullable();              // = début d'exécution
            $table->foreignId('contract_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('service_order_file_id')->nullable()->constrained('files')->nullOnDelete();
            // Étape 8
            $table->date('registration_on')->nullable();
            $table->string('registration_base', 4)->nullable();        // HTVA ou TTC
            $table->unsignedBigInteger('registration_duty')->nullable();   // droit d'enregistrement (saisi)
            $table->decimal('registration_rate', 5, 2)->nullable();       // taux appliqué, figé à la validation
            $table->unsignedBigInteger('registration_total')->nullable();
            $table->timestamp('registration_validated_at')->nullable();
            $table->foreignId('registration_validated_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Compteurs des numéros de documents (PF-2026-001…), par structure, type et année.
        Schema::create('document_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('year')->default(0);
            $table->unsignedInteger('last')->default(0);
            $table->unique(['structure_id', 'kind', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_counters');
        Schema::table('markets', function (Blueprint $table) {
            foreach (['appeal_file_id', 'contract_file_id', 'service_order_file_id', 'registration_validated_by'] as $fk) {
                $table->dropConstrainedForeignId($fk);
            }
            $table->dropColumn(['result_remarks', 'appeal_arguments', 'appeal_date', 'appeal_status', 'proforma_number', 'proforma_date',
                'contract_received_on', 'contract_sent_on', 'contract_returned_on', 'service_order_on',
                'registration_on', 'registration_base', 'registration_duty', 'registration_rate', 'registration_total', 'registration_validated_at']);
        });
        Schema::table('market_items', fn (Blueprint $t) => $t->dropColumn(['awarded_quantity', 'awarded_unit_price']));
        Schema::table('market_lots', fn (Blueprint $t) => $t->dropColumn('result'));
    }
};

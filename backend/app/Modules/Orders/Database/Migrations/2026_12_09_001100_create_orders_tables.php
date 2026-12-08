<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marchés privés : commande d'un client, sans appel d'offres.
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('order_type', 12)->default('locale');      // locale | exterieure
            $table->date('ordered_on');
            $table->string('client_reference')->nullable();            // n° du bon de commande du client
            $table->string('amounts_mode', 4)->default('HTVA');        // HTVA | TTC
            $table->string('discount_type', 10)->nullable();           // percent | amount
            $table->decimal('discount_value', 14, 3)->nullable();
            $table->text('notes')->nullable();
            $table->json('external')->nullable();                      // fournisseur, transport, douane, livraison
            $table->string('proforma_number', 40)->nullable();
            $table->date('proforma_date')->nullable();
            $table->date('confirmed_on')->nullable();
            $table->foreignId('confirmation_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('invoice_number', 40)->nullable();
            $table->date('invoice_date')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->string('status', 20)->default('brouillon');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['structure_id', 'status']);
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('designation');
            $table->string('brand', 120)->nullable();
            $table->string('unit', 120)->nullable();                   // conditionnement
            $table->decimal('quantity', 14, 3);
            $table->unsignedBigInteger('unit_price');
        });

        Schema::create('order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->date('delivered_on');
            $table->string('place')->nullable();
            $table->string('receiver')->nullable();
            $table->foreignId('signed_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('order_delivery_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->unique(['order_delivery_id', 'order_line_id'], 'odl_delivery_line_unique');
        });

        Schema::create('order_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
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
        foreach (['order_receipts', 'order_delivery_lines', 'order_deliveries', 'order_lines', 'orders'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

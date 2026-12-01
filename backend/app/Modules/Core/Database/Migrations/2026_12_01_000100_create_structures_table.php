<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('structures', function (Blueprint $table) {
            $table->id();
            // Identité
            $table->string('name');
            $table->string('acronym', 40)->nullable();
            $table->string('legal_form', 40)->nullable();
            $table->string('rccm', 60)->nullable();
            $table->string('ifu', 40)->nullable();
            $table->string('bank_account')->nullable();
            $table->string('address')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('phone', 120)->nullable();
            $table->string('email')->nullable();
            // Signataire des documents
            $table->string('signatory_name')->nullable();
            $table->string('signatory_title')->nullable();
            $table->date('signatory_birth_date')->nullable();
            $table->string('signatory_birth_place')->nullable();
            $table->string('signatory_id_number', 60)->nullable();
            // Identité visuelle
            $table->string('brand_color', 9)->nullable();
            $table->string('accent_color', 9)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('header_path')->nullable();
            $table->string('footer_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('stamp_path')->nullable();

            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('structures');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Locataires : particuliers ou sociétés (représentées par une personne de contact).
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->default('individual');
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('company_name', 150)->nullable();
            $table->string('tax_id', 50)->nullable()->comment('Matricule fiscal d\'une société');
            $table->date('birth_date')->nullable();
            $table->string('national_id', 50)->nullable();
            $table->date('national_id_issued_on')->nullable();
            $table->string('national_id_issued_place', 100)->nullable();
            $table->string('occupation', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('phone_alt', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('guarantor_name', 150)->nullable();
            $table->string('guarantor_phone', 30)->nullable();
            $table->string('guarantor_national_id', 50)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archive_reason')->nullable();
            $table->string('discount_type', 10)->nullable()->comment('percent ou amount');
            $table->decimal('discount_value', 12, 3)->nullable();
            $table->string('discount_reason', 150)->nullable();
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
            $table->index('company_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};

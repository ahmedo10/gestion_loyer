<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contrats de location (texte figé à la signature, légalisation, enregistrement fiscal),
     * leurs avenants et les pièces du dossier (contrat signé scanné, CIN, état des lieux…).
     */
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained();
            $table->foreignId('renewed_from_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->string('number', 30)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->string('language', 2)->default('fr')->comment('Langue d\'impression par défaut : fr ou ar');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('rent_amount', 12, 3)->default(0);
            $table->decimal('deposit', 12, 3)->default(0);
            $table->text('special_clauses')->nullable();
            $table->text('special_clauses_ar')->nullable();
            $table->date('signed_on')->nullable();
            $table->json('signed_content')->nullable()->comment('Texte du contrat figé à la signature, par langue');
            $table->date('legalized_on')->nullable();
            $table->string('legalization_office', 150)->nullable()->comment('Municipalité où les signatures sont légalisées');
            $table->string('legalization_number', 50)->nullable();
            $table->date('registered_on')->nullable();
            $table->string('registration_office', 150)->nullable()->comment('Recette des finances');
            $table->string('registration_number', 50)->nullable()->comment('N° de quittance d\'enregistrement');
            $table->decimal('registration_fees', 12, 3)->nullable();
            $table->date('terminated_on')->nullable();
            $table->string('termination_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['lease_id', 'status']);
        });

        Schema::create('contract_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('kind', 20);
            $table->date('effective_on');
            $table->decimal('previous_rent', 12, 3)->nullable();
            $table->decimal('new_rent_amount', 12, 3)->nullable();
            $table->date('previous_end_date')->nullable();
            $table->date('new_end_date')->nullable();
            $table->text('description')->nullable();
            $table->text('description_ar')->nullable();
            $table->date('signed_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['contract_id', 'number']);
        });

        Schema::create('contract_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('title', 150);
            $table->string('path');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contract_documents');
        Schema::dropIfExists('contract_amendments');
        Schema::dropIfExists('contracts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Locations (longue durée facturée au mois, courte durée facturée au jour)
     * et charges ou services facturés en plus du loyer.
     */
    public function up(): void
    {
        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('property_id')->constrained();
            $table->string('kind', 20)->comment('long_term : loyer mensuel ; short_term : tarif journalier');
            $table->string('status', 20)->default('reserved')->index();
            $table->date('start_date');
            $table->date('planned_end_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('rent_amount', 12, 3)->default(0)->comment('Loyer mensuel ou tarif journalier selon kind');
            $table->decimal('deposit', 12, 3)->default(0);
            $table->decimal('deposit_returned', 12, 3)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['property_id', 'status']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('charge_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->decimal('default_amount', 12, 3)->default(0);
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('lease_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->foreignId('charge_type_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 3)->default(0)->comment('Par mois (longue durée) ou forfait (courte durée)');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['lease_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lease_charges');
        Schema::dropIfExists('charge_types');
        Schema::dropIfExists('leases');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Caisse, factures et lignes, paiements et leur affectation aux factures.
     * Montants en dinars tunisiens : trois décimales (millimes).
     */
    public function up(): void
    {
        Schema::create('cash_register_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('open');
            $table->foreignId('opened_by')->constrained('users');
            $table->timestamp('opened_at');
            $table->decimal('opening_amount', 12, 3)->default(0)->comment('Fond de caisse');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('total_cash_in', 12, 3)->default(0);
            $table->decimal('total_cash_out', 12, 3)->default(0);
            $table->decimal('expected_amount', 12, 3)->default(0)->comment('Fond + entrées - sorties');
            $table->decimal('closing_amount', 12, 3)->nullable()->comment('Montant compté');
            $table->decimal('discrepancy', 12, 3)->nullable()->comment('Compté - attendu');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'opened_at']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('lease_id')->nullable()->constrained();
            $table->string('kind', 20)->default('rent')->comment('rent : loyer mensuel ; booking : courte durée ; extra : facture spécifique');
            $table->char('period', 7)->comment('AAAA-MM');
            $table->string('label', 150)->nullable();
            $table->decimal('amount', 12, 3);
            $table->decimal('paid_amount', 12, 3)->default(0);
            $table->date('due_date');
            $table->string('status', 20)->default('unpaid');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['lease_id', 'period']);
            $table->index(['status', 'due_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->comment('rent, fee, discount');
            $table->string('label', 150);
            $table->decimal('amount', 12, 3)->comment('Négatif pour une remise');
            $table->boolean('is_automatic')->default(false)->comment('Calculée depuis la location (loyer, charges, remise permanente)');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 20)->unique();
            $table->foreignId('tenant_id')->constrained();
            $table->decimal('amount', 12, 3);
            $table->string('method', 20)->default('cash');
            $table->string('reference', 100)->nullable();
            $table->dateTime('paid_at')->index();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cash_register_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'cancelled_at']);
        });

        // Part d'un paiement affectée à une facture (recalculée par App\Actions\Billing\AllocatePayments)
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 3);
            $table->timestamps();

            $table->unique(['payment_id', 'invoice_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('cash_register_sessions');
    }
};

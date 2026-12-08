<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('stay_id')->nullable()->change();
            $table->string('kind', 20)->default('rent')->after('stay_id')->comment('rent : loyer d\'un séjour ; extra : facture spécifique');
            $table->string('label', 150)->nullable()->after('period')->comment('Intitulé d\'une facture spécifique');
            $table->text('notes')->nullable()->after('status');
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->comment('rent, fee, discount');
            $table->string('label', 150);
            $table->decimal('amount', 12, 3)->comment('Négatif pour une remise');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Chaque facture existante devient une ligne « Loyer » de son montant
        DB::statement("INSERT INTO invoice_lines (invoice_id, type, label, amount, created_at, updated_at)
            SELECT id, 'rent', 'Loyer', amount, created_at, updated_at FROM invoices");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['kind', 'label', 'notes']);
        });
    }
};

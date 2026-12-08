<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_register_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('open'); // 'open', 'closed'
            $table->foreignId('opened_by')->constrained('users');
            $table->timestamp('opened_at');
            $table->decimal('opening_amount', 12, 3)->default(0); // Fond de caisse
            
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('total_cash_in', 12, 3)->default(0);
            $table->decimal('total_cash_out', 12, 3)->default(0);
            $table->decimal('expected_amount', 12, 3)->default(0); // opening + in - out
            $table->decimal('closing_amount', 12, 3)->nullable(); // Montant physique compté
            $table->decimal('discrepancy', 12, 3)->nullable(); // closing - expected (écart)
            
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'opened_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('cash_register_session_id')->nullable()->after('received_by')->constrained('cash_register_sessions')->nullOnDelete();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('cash_register_session_id')->nullable()->after('reviewed_by')->constrained('cash_register_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['cash_register_session_id']);
            $table->dropColumn('cash_register_session_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['cash_register_session_id']);
            $table->dropColumn('cash_register_session_id');
        });

        Schema::dropIfExists('cash_register_sessions');
    }
};

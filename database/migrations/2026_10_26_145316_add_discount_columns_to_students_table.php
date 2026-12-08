<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remise permanente d'un résident, appliquée au loyer de chaque facture mensuelle.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('discount_type', 10)->nullable()->after('archive_reason')->comment('percent ou amount');
            $table->decimal('discount_value', 12, 3)->nullable()->after('discount_type');
            $table->string('discount_reason', 150)->nullable()->after('discount_value');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value', 'discount_reason']);
        });
    }
};

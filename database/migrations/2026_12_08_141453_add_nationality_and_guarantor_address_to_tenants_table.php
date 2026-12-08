<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nationalité du locataire et adresse du garant, reprises dans le contrat de location.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('nationality', 60)->nullable()->after('birth_date');
            $table->string('guarantor_address')->nullable()->after('guarantor_national_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['nationality', 'guarantor_address']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->date('national_id_issued_on')->nullable()->after('national_id');
            $table->string('national_id_issued_place', 100)->nullable()->after('national_id_issued_on');
            $table->string('occupation', 150)->nullable()->after('national_id_issued_place')->comment('Profession ou qualité, reprise dans le contrat');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['national_id_issued_on', 'national_id_issued_place', 'occupation']);
        });
    }
};

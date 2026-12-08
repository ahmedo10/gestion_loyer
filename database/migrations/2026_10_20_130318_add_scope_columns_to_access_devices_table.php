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
        Schema::table('access_devices', function (Blueprint $table) {
            $table->foreignId('building_id')->nullable()->after('location')->constrained('buildings')->nullOnDelete();
            $table->integer('floor')->nullable()->after('building_id')->comment('Étage desservi ; NULL = accès général / tous étages');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('building_id');
            $table->dropColumn('floor');
        });
    }
};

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
            $table->string('direction', 10)->nullable()->after('purpose')->comment('Sens imposé (in/out) ; NULL = selon la touche pressée sur la pointeuse');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_devices', function (Blueprint $table) {
            $table->dropColumn('direction');
        });
    }
};

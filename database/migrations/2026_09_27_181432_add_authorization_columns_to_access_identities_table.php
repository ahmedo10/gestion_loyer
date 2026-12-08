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
        Schema::table('access_identities', function (Blueprint $table) {
            $table->string('suspended_reason')->nullable()->after('is_enabled');
            $table->boolean('device_authorized')->nullable()->after('suspended_reason')->comment('Dernier état envoyé aux pointeuses');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_identities', function (Blueprint $table) {
            $table->dropColumn(['suspended_reason', 'device_authorized']);
        });
    }
};

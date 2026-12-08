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
        Schema::create('access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pin', 20)->nullable();
            $table->nullableMorphs('holder');
            $table->string('direction', 10)->default('unknown');
            $table->string('verify_mode', 20)->nullable();
            $table->boolean('granted')->default(true);
            $table->dateTime('occurred_at')->index();
            $table->string('source', 10)->default('device');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['access_device_id', 'pin', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('access_logs');
    }
};

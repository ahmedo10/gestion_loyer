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
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained();
            $table->string('number', 20);
            $table->smallInteger('floor')->default(0);
            $table->unsignedTinyInteger('capacity');
            $table->decimal('monthly_fee', 10, 2)->default(0);
            $table->string('status', 20)->default('available');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['building_id', 'number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};

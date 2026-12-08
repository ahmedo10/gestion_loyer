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
        Schema::create('access_identities', function (Blueprint $table) {
            $table->id();
            $table->string('pin', 20)->unique();
            $table->morphs('holder');
            $table->string('card_number', 30)->nullable()->unique();
            $table->boolean('is_enabled')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['holder_type', 'holder_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('access_identities');
    }
};

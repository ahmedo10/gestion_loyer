<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Immeubles (regroupement facultatif) et biens loués : logements, locaux, véhicules, matériel.
     */
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 30)->unique();
            $table->string('name', 150);
            $table->string('type', 20)->index();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->smallInteger('floor')->nullable();
            $table->decimal('area', 8, 2)->nullable()->comment('Surface en m²');
            $table->unsignedTinyInteger('rooms_count')->nullable();
            $table->boolean('furnished')->default(false);
            $table->string('identifier', 100)->nullable()->comment('Immatriculation, numéro de série…');
            $table->string('rental_mode', 20)->default('long_term');
            $table->decimal('monthly_rent', 12, 3)->default(0);
            $table->decimal('daily_rate', 12, 3)->default(0);
            $table->decimal('deposit', 12, 3)->default(0);
            $table->string('status', 20)->default('available')->index();
            $table->text('description')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('properties');
        Schema::dropIfExists('buildings');
    }
};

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
        Schema::create('stays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained();
            $table->foreignId('bed_id')->nullable()->constrained();
            $table->string('status', 20)->default('pending')->index();
            $table->date('start_date');
            $table->date('planned_end_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('monthly_fee', 10, 2)->default(0);
            $table->decimal('deposit', 10, 2)->default(0);
            $table->decimal('deposit_returned', 10, 2)->nullable();
            $table->boolean('with_meals')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Garanties en base : un lit n'a qu'un occupant actif,
            // un étudiant n'a qu'un séjour ouvert (en attente ou actif).
            $table->unsignedBigInteger('active_bed_id')->nullable()->storedAs("IF(status = 'active', bed_id, NULL)")->unique();
            $table->unsignedBigInteger('open_student_id')->nullable()->storedAs("IF(status IN ('pending', 'active'), student_id, NULL)")->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stays');
    }
};

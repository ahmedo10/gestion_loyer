<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->decimal('default_monthly_price', 12, 3)->default(0);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stay_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('stays')->cascadeOnDelete();
            $table->foreignId('subscription_service_id')->constrained('subscription_services')->cascadeOnDelete();
            $table->decimal('monthly_price', 12, 3)->default(0);
            $table->date('start_date');
            $table->date('planned_end_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['stay_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_subscriptions');
        Schema::dropIfExists('subscription_services');
    }
};

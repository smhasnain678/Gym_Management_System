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
        Schema::create('member_workout_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('plan_name', 150);
            $table->string('fitness_goal', 50)->default('General Fitness');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('member_workout_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_workout_plan_id')->constrained('member_workout_plans')->cascadeOnDelete();
            $table->string('exercise_name', 150);
            $table->string('target_muscle_group', 50);
            $table->unsignedInteger('sets')->default(3);
            $table->string('reps', 50)->default('10');
            $table->unsignedInteger('rest_interval')->nullable();
            $table->unsignedInteger('order_index')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_workout_exercises');
        Schema::dropIfExists('member_workout_plans');
    }
};


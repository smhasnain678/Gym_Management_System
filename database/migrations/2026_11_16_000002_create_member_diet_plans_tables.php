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
        Schema::create('member_diet_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('plan_name', 150);
            $table->string('fitness_goal', 50)->default('General Fitness');
            $table->unsignedInteger('target_calories')->nullable();
            $table->unsignedInteger('protein_grams')->nullable();
            $table->unsignedInteger('carbs_grams')->nullable();
            $table->unsignedInteger('fat_grams')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('member_diet_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_diet_plan_id')->constrained('member_diet_plans')->cascadeOnDelete();
            $table->string('meal_name', 100);
            $table->string('timing', 50)->nullable();
            $table->text('food_items')->nullable();
            $table->string('portion_size', 150)->nullable();
            $table->unsignedInteger('calories')->nullable();
            $table->unsignedInteger('protein_grams')->nullable();
            $table->unsignedInteger('carbs_grams')->nullable();
            $table->unsignedInteger('fat_grams')->nullable();
            $table->unsignedInteger('order_index')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_diet_meals');
        Schema::dropIfExists('member_diet_plans');
    }
};


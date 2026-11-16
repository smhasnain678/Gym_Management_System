<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberWorkoutExercise extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_workout_plan_id',
        'exercise_name',
        'target_muscle_group',
        'sets',
        'reps',
        'rest_interval',
        'order_index',
    ];

    public function workoutPlan(): BelongsTo
    {
        return $this->belongsTo(MemberWorkoutPlan::class, 'member_workout_plan_id');
    }
}


<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberDietMeal extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_diet_plan_id',
        'meal_name',
        'timing',
        'food_items',
        'portion_size',
        'calories',
        'protein_grams',
        'carbs_grams',
        'fat_grams',
        'order_index',
    ];

    public function dietPlan(): BelongsTo
    {
        return $this->belongsTo(MemberDietPlan::class, 'member_diet_plan_id');
    }
}


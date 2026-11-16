<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberDietPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_id',
        'created_by',
        'plan_name',
        'fitness_goal',
        'target_calories',
        'protein_grams',
        'carbs_grams',
        'fat_grams',
        'start_date',
        'end_date',
        'status',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function meals(): HasMany
    {
        return $this->hasMany(MemberDietMeal::class, 'member_diet_plan_id')->orderBy('order_index');
    }
}


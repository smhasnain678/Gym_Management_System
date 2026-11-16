<?php

namespace App\Models;

use App\Services\MemberCodeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'trainer_id',
        'code',
        'user_id',
        'name',
        'email',
        'phone',
        'date_of_birth',
        'gender',
        'profile_photo',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'medical_notes',
        'height',
        'weight',
        'blood_group',
        'joining_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joining_date'  => 'date',
            'height'        => 'decimal:2',
            'weight'        => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Member $member) {
            if (empty($member->code)) {
                $member->code = app(MemberCodeService::class)->next();
            }
        });

        static::deleted(function (Member $member) {
            if ($member->user_id) {
                User::where('id', $member->user_id)->update(['is_active' => false]);
            }
        });
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(MemberMembership::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function feePayments(): HasMany
    {
        return $this->hasMany(FeePayment::class);
    }

    public function workoutPlans(): HasMany
    {
        return $this->hasMany(MemberWorkoutPlan::class)->orderByDesc('start_date');
    }

    public function activeWorkoutPlan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MemberWorkoutPlan::class)->where('status', 'active')->latestOfMany('start_date');
    }

    public function dietPlans(): HasMany
    {
        return $this->hasMany(MemberDietPlan::class)->orderByDesc('start_date');
    }

    public function activeDietPlan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MemberDietPlan::class)->where('status', 'active')->latestOfMany('start_date');
    }
}

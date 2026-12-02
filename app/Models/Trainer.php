<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trainer extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'email',
        'phone',
        'gender',
        'date_of_birth',
        'specialization',
        'bio',
        'address',
        'profile_photo',
        'salary',
        'joining_date',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joining_date'  => 'date',
            'salary'        => 'decimal:2',
            'is_active'     => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (Trainer $trainer) {
            if ($trainer->user_id) {
                User::where('id', $trainer->user_id)->update(['is_active' => false]);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }
}

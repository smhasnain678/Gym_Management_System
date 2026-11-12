<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'profile_photo',
        'role',
        'is_active',
        'last_login_at',
        'email_verified_at',
        'remember_token',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isTrainer(): bool
    {
        return $this->role === 'trainer';
    }

    public function isReceptionist(): bool
    {
        return $this->role === 'receptionist';
    }

    public function isMember(): bool
    {
        return $this->role === 'member';
    }

    public function getIsTemporaryPasswordAttribute(): bool
    {
        return (bool) ($this->attributes['is_temporary_password'] ?? session('temporary_password', false));
    }

    public function member(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Member::class);
    }

    public function trainer(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Trainer::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    public function givePermission(string $permission): void
    {
        $this->permissions()->firstOrCreate(['permission' => $permission]);
    }

    public function revokePermission(string $permission): void
    {
        $this->permissions()->where('permission', $permission)->delete();
    }

    public function syncPermissions(array $permissions): void
    {
        $this->permissions()->delete();
        $records = array_map(fn ($perm) => ['user_id' => $this->id, 'permission' => $perm], $permissions);
        if (! empty($records)) {
            $this->permissions()->createMany($records);
        }
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        // Admin bypass
        if ($this->isAdmin()) {
            return true;
        }

        // Admin Invariants: Non-admins can NEVER access admin invariant actions
        $adminInvariants = config('permissions.admin_invariants', []);
        foreach ($adminInvariants as $pattern) {
            if (Str::is($pattern, $permission)) {
                return false;
            }
        }

        // Role Ceiling Guard: Must be explicitly permitted in the role ceiling
        $ceiling = config("permissions.ceilings.{$this->role}", []);
        if (! in_array($permission, $ceiling, true)) {
            return false;
        }

        // User Grant Check: Must have explicit grant in user_permissions
        if ($this->relationLoaded('permissions')) {
            return $this->permissions->contains('permission', $permission);
        }

        return $this->permissions()->where('permission', $permission)->exists();
    }
}

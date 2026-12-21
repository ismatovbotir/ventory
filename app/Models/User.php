<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUlids, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'role_id',
        'holding_id',
        'name',
        'locale',
        'phone',
        'telegram',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'telegram_chat_id',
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
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Every company user is also an employee: name, phone and deactivation follow the user. */
    protected static function booted(): void
    {
        static::saved(function (User $user): void {
            if ($user->wasRecentlyCreated || $user->wasChanged(['holding_id', 'name', 'phone', 'deactivated_at'])) {
                Employee::syncFrom($user);
            }
        });
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function holding(): BelongsTo
    {
        return $this->belongsTo(Holding::class);
    }

    /** Regions a regional manager looks after. */
    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(Region::class);
    }

    /** Branches a branch-staff user works in. */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    /** True when the user has one of these role keys. */
    public function hasRole(string ...$keys): bool
    {
        return in_array($this->role?->key, $keys, true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    public function isOwner(): bool
    {
        return $this->hasRole(Role::OWNER);
    }

    /** Left the company: can't sign in and can't be chosen; their name stays in the history. */
    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /** True when the user's company is approved (always true for the super admin). */
    public function hasActiveCompany(): bool
    {
        return $this->isSuperAdmin() || (bool) $this->holding?->isActive();
    }
}

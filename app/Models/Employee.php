<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person working in the company: who is responsible for devices and areas, and who confirms
 * handovers with their badge. Every user has one (kept in step by User), others have no login.
 * Never deleted, only deactivated.
 */
class Employee extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'user_id', 'location_id', 'name', 'position', 'phone', 'badge_code', 'deactivated_at'];

    /** The badge confirms handovers: it is shown only on the Employees page and the printed badge. */
    protected $hidden = ['badge_code'];

    protected function casts(): array
    {
        return ['deactivated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Employee $employee): void {
            $employee->badge_code ??= self::newBadgeCode();
        });
    }

    /** Hard to guess, short enough for a barcode, no look-alike characters. */
    public static function newBadgeCode(): string
    {
        $code = '';
        for ($i = 0; $i < 12; $i++) {
            $code .= '23456789ABCDEFGHJKMNPQRSTVWXYZ'[random_int(0, 29)];
        }

        return $code;
    }

    /** Create or update the employee of a user; $existing links a person who had no login until now. */
    public static function syncFrom(User $user, ?self $existing = null): void
    {
        if (! $user->holding_id) {
            return;
        }
        Tenant::asSystem(function () use ($user, $existing) {
            $employee = $existing ?? self::firstOrNew(['user_id' => $user->id]);
            $employee->fill(['holding_id' => $user->holding_id, 'user_id' => $user->id, 'name' => $user->name,
                'phone' => $user->phone ?? $employee->phone, 'deactivated_at' => $user->deactivated_at])->save();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Devices this person is responsible for. */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /** "Dilnoza Rahimova, cashier" for selects and documents. */
    public function label(): string
    {
        return $this->name.($this->position ? ', '.$this->position : '');
    }
}

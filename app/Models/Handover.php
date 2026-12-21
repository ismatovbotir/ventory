<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Devices handed to a person, passed to another person, or given back to a warehouse. The devices
 * move at once or, if the company wants it (Holding::handover_badge), when that person's badge is scanned. Changes go through App\Services\HandoverService.
 */
class Handover extends Model
{
    use BelongsToTenant, HasUlids;

    /** From a warehouse to a person at a branch. */
    public const GIVE = 'give';

    /** From one person to another inside a branch. */
    public const ASSIGN = 'assign';

    /** From a person back to a warehouse. */
    public const RETURN = 'return';

    public const TYPES = [self::GIVE, self::ASSIGN, self::RETURN];

    /** Waits for the badge; its devices are reserved. */
    public const WAITING = 'waiting';

    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::WAITING, self::CONFIRMED, self::CANCELLED];

    public const BADGES = [self::WAITING => 'b-amb', self::CONFIRMED => 'b-grn', self::CANCELLED => 'b-gry'];

    protected $fillable = ['holding_id', 'number', 'type', 'status', 'badge', 'employee_id', 'warehouse_id', 'branch_id', 'area_id', 'spot_id', 'comment',
        'user_id', 'confirmed_by', 'confirmed_at', 'cancelled_by', 'cancelled_at'];

    protected $attributes = ['status' => self::WAITING, 'badge' => false];

    protected function casts(): array
    {
        return ['badge' => 'boolean', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(HandoverItem::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function spot(): BelongsTo
    {
        return $this->belongsTo(Spot::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** Documents of the branches and warehouses the user may see (App\Support\Visibility). */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (Visibility::limited($user)) {
            $query->where(fn ($q) => $q->whereIn('branch_id', Visibility::branchIds($user))->orWhereIn('warehouse_id', Visibility::warehouseIds($user)));
        }
    }

    public function code(): string
    {
        return sprintf('HO-%06d', $this->number);
    }

    public function isWaiting(): bool
    {
        return $this->status === self::WAITING;
    }

    /** Where the devices come from. */
    public function fromName(): string
    {
        return ($this->type === self::GIVE ? $this->warehouse?->name : $this->branch?->name) ?? '—';
    }

    /** Where the devices go. */
    public function toName(): string
    {
        return $this->type === self::RETURN ? ($this->warehouse?->name ?? '—')
            : collect([$this->branch?->name, $this->area?->name, $this->spot?->name])->filter()->implode(' · ');
    }
}

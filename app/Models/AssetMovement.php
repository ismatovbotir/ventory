<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One entry of a unit's history. Append-only: never updated or deleted. */
class AssetMovement extends Model
{
    use BelongsToTenant, HasUlids;

    public const RECEIVE = 'receive';

    public const TRANSFER = 'transfer';

    public const ISSUE = 'issue';

    public const RETURN = 'return';

    public const WRITE_OFF = 'writeoff';

    public const TO_SUPPLIER = 'to_supplier';

    /** Another spot inside the same branch. */
    public const RELOCATE = 'relocate';

    /** Seen in place during an on-site check. */
    public const VERIFY = 'verify';

    /** Inventory number changed (e.g. the ERP number entered later). */
    public const RENUMBER = 'renumber';

    /** ERP number set or changed (the company's own accounting number, next to the inventory number). */
    public const ERP = 'erp';

    /** Sent to a service center for repair, and back (module 05). */
    public const TO_SERVICE = 'to_service';

    public const FROM_SERVICE = 'from_service';

    /** A spare part was replaced in the device (see PartReplacement). */
    public const PART = 'part';

    /** Changed by a correction document (added existing device, written off as missing, data fixed). */
    public const CORRECTION = 'correction';

    /** Found at another place by an inventory count and registered there. */
    public const COUNT = 'count';

    /** Passed to another responsible person at the same branch (a handover document). */
    public const ASSIGN = 'assign';

    public const IN_USE = 'in_use'; // the put-into-use date was set or changed on the device page

    public const TYPES = [self::RECEIVE, self::TRANSFER, self::ISSUE, self::RELOCATE, self::VERIFY, self::RETURN, self::WRITE_OFF, self::TO_SUPPLIER, self::TO_SERVICE, self::FROM_SERVICE, self::RENUMBER, self::ERP, self::PART, self::CORRECTION, self::COUNT, self::ASSIGN, self::IN_USE];

    public const UPDATED_AT = null;

    protected $fillable = [
        'holding_id', 'asset_id', 'type', 'reason', 'from_warehouse_id', 'from_branch_id',
        'to_warehouse_id', 'to_branch_id', 'to_area_id', 'to_spot_id', 'to_employee_id', 'status_after', 'comment', 'user_id', 'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Movements are append-only.'));
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function typeLabel(): string
    {
        return __('move.'.$this->type);
    }

    public function toSpot(): BelongsTo
    {
        return $this->belongsTo(Spot::class, 'to_spot_id');
    }

    public function toArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'to_area_id');
    }

    /** Responsible person after the movement. */
    public function toEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }

    public function fromName(): string
    {
        return $this->fromWarehouse?->name ?? $this->fromBranch?->name ?? '—';
    }

    public function toName(): string
    {
        return $this->toWarehouse?->name
            ?? (collect([$this->toBranch?->name, $this->toArea?->is_main ? null : $this->toArea?->name, $this->toSpot?->name])->filter()->implode(' · ') ?: '—');
    }
}

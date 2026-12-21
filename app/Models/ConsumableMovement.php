<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only consumables log: receive, transfer, issue (to a branch, optionally a device), writeoff. */
class ConsumableMovement extends Model
{
    use BelongsToTenant, HasUlids;

    public const RECEIVE = 'receive';

    public const TRANSFER = 'transfer';

    public const ISSUE = 'issue';

    public const WRITE_OFF = 'writeoff';

    public const TYPES = [self::RECEIVE, self::TRANSFER, self::ISSUE, self::WRITE_OFF];

    public const UPDATED_AT = null;

    protected $fillable = ['holding_id', 'consumable_id', 'consumable_receipt_id', 'type', 'quantity', 'from_warehouse_id', 'to_warehouse_id', 'branch_id',
        'asset_id', 'supplier', 'supplier_inn', 'invoice_number', 'comment', 'user_id'];

    protected function casts(): array
    {
        return ['quantity' => 'float'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Movements are append-only.'));
    }

    public function consumable(): BelongsTo
    {
        return $this->belongsTo(Consumable::class);
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return __('cmove.'.$this->type);
    }
}

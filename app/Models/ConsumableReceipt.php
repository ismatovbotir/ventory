<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A consumable receipt: one delivery of consumables into a warehouse. Lines (item, quantity, price
 * per unit) live in `lines`; posting writes a receive movement per line (consumable_movements.consumable_receipt_id).
 * All changes go through ConsumableService (saveReceipt, postReceipt, unpostReceipt).
 */
class ConsumableReceipt extends Model
{
    use BelongsToTenant, HasUlids;

    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    protected $fillable = ['holding_id', 'number', 'status', 'date', 'warehouse_id', 'supplier_inn', 'sale_id', 'invoice_number', 'comment', 'lines', 'user_id', 'posted_at'];

    protected $attributes = ['status' => self::DRAFT];

    protected function casts(): array
    {
        return ['date' => 'date', 'lines' => 'array', 'posted_at' => 'datetime'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** The seller's document this receipt was made from (Incoming sales), if any. */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (Visibility::limited($user)) {
            $query->whereIn('warehouse_id', Visibility::warehouseIds($user));
        }
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function code(): string
    {
        return sprintf('CN-%06d', $this->number);
    }

    public function total(): float
    {
        return (float) collect($this->lines)->sum(fn ($l) => (float) $l['quantity'] * (float) ($l['price'] ?? 0));
    }

    /** Lines with their items loaded. */
    public function items(): Collection
    {
        $items = Consumable::with('unit')->whereKey(collect($this->lines)->pluck('consumable_id')->unique())->get()->keyBy('id');

        return collect($this->lines)->map(fn ($l) => (object) ($l + ['item' => $items[$l['consumable_id']] ?? null]));
    }
}

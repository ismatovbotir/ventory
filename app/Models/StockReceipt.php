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
 * A receipt document: one delivery into a warehouse. A draft keeps its lines
 * in `lines`; once posted, each line is one device (assets.receipt_id).
 */
class StockReceipt extends Model
{
    use BelongsToTenant, HasUlids;

    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    protected $fillable = ['holding_id', 'number', 'status', 'lines', 'posted_at', 'date', 'warehouse_id', 'supplier_inn', 'sale_id', 'invoice_number', 'warranty_until', 'comment', 'user_id'];

    protected $attributes = ['status' => self::DRAFT];

    protected function casts(): array
    {
        return ['date' => 'date', 'warranty_until' => 'date', 'lines' => 'array', 'posted_at' => 'datetime'];
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** Number of devices: draft lines, or the devices of a posted receipt. */
    public function deviceCount(): int
    {
        return $this->isDraft() ? count($this->lines ?? []) : ($this->assets_count ?? $this->assets()->count());
    }

    /** Total price: draft lines, or the devices' purchase prices. */
    public function total(): float
    {
        return $this->isDraft()
            ? (float) collect($this->lines ?? [])->sum(fn ($l) => (float) ($l['price'] ?? 0))
            : (float) ($this->assets_sum_purchase_price ?? $this->assets()->sum('purchase_price'));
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

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'receipt_id');
    }

    /** Limited users (branch staff, regional managers) see receipts into their warehouses only. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (Visibility::limited($user)) {
            $query->whereIn('warehouse_id', Visibility::warehouseIds($user));
        }
    }

    public function code(): string
    {
        return sprintf('RC-%06d', $this->number);
    }
}

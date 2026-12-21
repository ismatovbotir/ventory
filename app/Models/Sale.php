<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * A sale between two companies on Ventory. The seller (holding_id) always sees it; the client
 * (buyer_holding_id) from the moment it is sent; nobody else. Changes go through App\Services\SaleService.
 */
class Sale extends Model
{
    use HasUlids;

    public const DRAFT = 'draft';

    /** Waits for the client; locked. */
    public const SENT = 'sent';

    /** The client accepted: the goods are in their stock. Final. */
    public const ACCEPTED = 'accepted';

    /** The client refused with a reason; the seller may correct and send it again. */
    public const REJECTED = 'rejected';

    public const STATUSES = [self::DRAFT, self::SENT, self::ACCEPTED, self::REJECTED];

    public const BADGES = [self::DRAFT => 'b-gry', self::SENT => 'b-amb', self::ACCEPTED => 'b-grn', self::REJECTED => 'b-red'];

    protected $fillable = ['holding_id', 'number', 'buyer_holding_id', 'buyer_inn', 'status', 'version', 'date', 'invoice_number', 'warranty_until', 'comment',
        'lines', 'goods', 'snapshot', 'user_id', 'sent_at', 'decided_by', 'decided_at', 'reject_reason', 'mapping'];

    protected $attributes = ['status' => self::DRAFT, 'version' => 0];

    protected function casts(): array
    {
        return ['date' => 'date', 'warranty_until' => 'date', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'version' => 'integer',
            'lines' => 'array', 'goods' => 'array', 'snapshot' => 'array', 'mapping' => 'array'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if ($tenant = Tenant::id()) {
                $query->where(fn ($q) => $q->where('sales.holding_id', $tenant)
                    ->orWhere(fn ($b) => $b->where('sales.buyer_holding_id', $tenant)->where('sales.status', '!=', self::DRAFT)));
            }
        });
        static::saving(function (self $sale) {
            $tenant = Tenant::id();
            if ($tenant && $sale->holding_id !== $tenant && $sale->buyer_holding_id !== $tenant) {
                throw new LogicException('Only the seller or its client can save this sale.');
            }
        });
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'buyer_holding_id');
    }

    /** The client's receipts made from this sale (tenant scoped: the seller finds none). */
    public function stockReceipt(): HasOne
    {
        return $this->hasOne(StockReceipt::class);
    }

    public function consumableReceipt(): HasOne
    {
        return $this->hasOne(ConsumableReceipt::class);
    }

    /** The seller's documents. */
    public function scopeSoldBy(Builder $query, User $user): void
    {
        $query->where('holding_id', $user->holding_id);
    }

    /** What sellers sent to this client. */
    public function scopeBoughtBy(Builder $query, User $user): void
    {
        $query->where('buyer_holding_id', $user->holding_id)->where('status', '!=', self::DRAFT);
    }

    public function code(): string
    {
        return sprintf('SL-%06d', $this->number);
    }

    public function isSent(): bool
    {
        return $this->status === self::SENT;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::REJECTED], true);
    }

    public function sellerName(): string
    {
        return $this->snapshot['seller']['name'] ?? '—';
    }

    public function buyerName(): string
    {
        return $this->snapshot['buyer']['name'] ?? $this->buyer?->name ?? '—';
    }

    /** The invoice number the client's receipts get. */
    public function invoice(): string
    {
        return filled($this->invoice_number) ? $this->invoice_number : $this->code();
    }

    public function total(): float
    {
        return (float) collect($this->lines)->sum(fn ($l) => (float) ($l['price'] ?? 0))
            + (float) collect($this->goods)->sum(fn ($g) => (float) $g['quantity'] * (float) ($g['price'] ?? 0));
    }
}

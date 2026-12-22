<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A supplier's answer to a tender (OF-000001 per supplier). The supplier (holding_id) and the
 * chain that asked (buyer_holding_id) see it; nobody else. Changes go through App\Services\OfferService.
 */
class Offer extends Model
{
    use HasUlids;

    /** Waits for the supplier's prices. */
    public const REQUESTED = 'requested';

    /** Prices sent; the supplier may change them until the chain picks. */
    public const OFFERED = 'offered';

    /** The supplier can't offer anything. */
    public const DECLINED = 'declined';

    /** The chain took some or all of its lines. */
    public const ACCEPTED = 'accepted';

    /** The request was closed without any of its lines. */
    public const NOT_CHOSEN = 'not_chosen';

    public const STATUSES = [self::REQUESTED, self::OFFERED, self::DECLINED, self::ACCEPTED, self::NOT_CHOSEN];

    public const BADGES = [self::REQUESTED => 'b-amb', self::OFFERED => 'b-blue', self::DECLINED => 'b-gry', self::ACCEPTED => 'b-grn', self::NOT_CHOSEN => 'b-gry'];

    protected $fillable = ['holding_id', 'number', 'tender_id', 'buyer_holding_id', 'status', 'version', 'request', 'lines', 'goods', 'services', 'service_agreement_id', 'snapshot',
        'delivery_days', 'valid_until', 'comment', 'chosen', 'user_id', 'sent_at', 'decided_by', 'decided_at', 'sale_id'];

    protected $attributes = ['status' => self::REQUESTED, 'version' => 0];

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'version' => 'integer', 'delivery_days' => 'integer',
            'request' => 'array', 'lines' => 'array', 'goods' => 'array', 'services' => 'array', 'snapshot' => 'array', 'chosen' => 'array'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if ($tenant = Tenant::id()) {
                $query->where(fn ($q) => $q->where('offers.holding_id', $tenant)->orWhere('offers.buyer_holding_id', $tenant));
            }
        });
        static::saving(function (self $offer) {
            $tenant = Tenant::id();
            if ($tenant && $offer->holding_id !== $tenant && $offer->buyer_holding_id !== $tenant) {
                throw new LogicException('Only the supplier or the chain that asked can save this offer.');
            }
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'holding_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'buyer_holding_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function code(): string
    {
        return sprintf('OF-%06d', $this->number);
    }

    /** The supplier may still change its prices: the chain hasn't picked yet. */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::REQUESTED, self::OFFERED], true);
    }

    /** Sent and not past its date: the chain may pick its lines. */
    public function isValid(): bool
    {
        return $this->status === self::OFFERED && (! $this->valid_until || $this->valid_until->gte(today()));
    }

    /** Line kinds: p = models, g = consumables, s = services (the field name in the request and in the offer). */
    public const KINDS = ['p' => 'lines', 'g' => 'goods', 's' => 'services'];

    /** "p:key" / "g:key" / "s:key" of every line it has a price for. */
    public function offeredKeys(): array
    {
        return collect(self::KINDS)->flatMap(fn ($field, $kind) => array_map(fn ($k) => $kind.':'.$k, array_keys($this->{$field} ?? [])))->all();
    }

    public function serviceAgreement(): BelongsTo
    {
        return $this->belongsTo(ServiceAgreement::class);
    }

    /** Price per unit of one line: the "all" price if every offered line is taken, else the "part" price. */
    public function priceFor(string $key, bool $all): ?float
    {
        [$kind, $k] = explode(':', $key, 2);
        $row = ($this->{self::KINDS[$kind]} ?? [])[$k] ?? null;

        return $row ? (float) ($all ? $row['price_all'] : ($row['price_part'] ?? $row['price_all'])) : null;
    }

    public function supplierName(): string
    {
        return $this->snapshot['supplier']['name'] ?? $this->supplier?->name ?? '—';
    }

    public function buyerName(): string
    {
        return $this->request['buyer']['name'] ?? '—';
    }

    /** What the chosen lines cost (accepted offers). */
    public function chosenTotal(): float
    {
        return (float) collect($this->chosen ?? [])->sum(function ($price, $key) {
            [$kind, $k] = explode(':', $key, 2);
            $q = collect($this->request[self::KINDS[$kind]] ?? [])->firstWhere('key', $k)['quantity'] ?? 0;

            return (float) $price * (float) $q;
        });
    }
}

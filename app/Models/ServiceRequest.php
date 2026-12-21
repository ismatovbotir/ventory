<?php

namespace App\Models;

use App\Models\Concerns\SharedWithCenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A repair of one device by a service center. Seen by the chain and the
 * center (App\Models\Concerns\SharedWithCenter). All changes go through
 * App\Services\ServiceRequestService.
 */
class ServiceRequest extends Model
{
    use HasUlids, SharedWithCenter;

    public const CREATED = 'created';

    public const SENT = 'sent';

    public const RECEIVED = 'received';

    public const IN_REPAIR = 'in_repair';

    public const REPAIRED = 'repaired';

    public const NOT_REPAIRED = 'not_repaired';

    public const RETURNED = 'returned';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::CREATED, self::SENT, self::RECEIVED, self::IN_REPAIR, self::REPAIRED, self::NOT_REPAIRED, self::RETURNED, self::CANCELLED];

    public const OPEN = [self::CREATED, self::SENT, self::RECEIVED, self::IN_REPAIR, self::REPAIRED, self::NOT_REPAIRED];

    public const BADGES = [
        self::CREATED => 'b-gry', self::SENT => 'b-blue', self::RECEIVED => 'b-blue', self::IN_REPAIR => 'b-amb',
        self::REPAIRED => 'b-grn', self::NOT_REPAIRED => 'b-red', self::RETURNED => 'b-gry', self::CANCELLED => 'b-gry',
    ];

    protected $fillable = ['holding_id', 'number', 'service_link_id', 'center_holding_id', 'asset_id', 'fault', 'is_warranty', 'status',
        'quote_amount', 'quote_note', 'quote_status', 'repair_note', 'parts', 'from_warehouse_id', 'from_branch_id', 'from_spot_id',
        'from_employee_id', 'user_id', 'sent_at', 'returned_at'];

    protected function casts(): array
    {
        return ['is_warranty' => 'boolean', 'parts' => 'array', 'quote_amount' => 'decimal:2', 'sent_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    // The chain's records, also readable by the center through the request.

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('tenant');
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(ServiceLink::class, 'service_link_id');
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id')->withoutGlobalScope('tenant');
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id')->withoutGlobalScope('tenant');
    }

    /** Who was responsible for the device before the repair. */
    public function fromEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_employee_id')->withoutGlobalScope('tenant');
    }

    public function fromSpot(): BelongsTo
    {
        return $this->belongsTo(Spot::class, 'from_spot_id')->withoutGlobalScope('tenant');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ServiceRequestEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN);
    }

    public function code(): string
    {
        return sprintf('SR-%06d', $this->number);
    }

    public function statusLabel(): string
    {
        return __('sr.'.$this->status);
    }

    public function fromName(): string
    {
        return $this->fromWarehouse?->name
            ?? ($this->fromBranch ? $this->fromBranch->name.($this->fromSpot ? ' · '.$this->fromSpot->name : '') : '—');
    }
}

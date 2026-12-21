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
 * A request inside a company: a device problem, consumables or new equipment for a branch.
 * All changes go through App\Services\TicketService, which also writes the history (TicketEvent).
 */
class Ticket extends Model
{
    use BelongsToTenant, HasUlids;

    public const DEVICE = 'device';

    public const CONSUMABLES = 'consumables';

    public const EQUIPMENT = 'equipment';

    public const TYPES = [self::DEVICE, self::CONSUMABLES, self::EQUIPMENT];

    public const NEW = 'new';

    public const IN_PROGRESS = 'in_progress';

    public const WAITING = 'waiting';

    public const DONE = 'done';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::NEW, self::IN_PROGRESS, self::WAITING, self::DONE, self::REJECTED];

    public const OPEN = [self::NEW, self::IN_PROGRESS, self::WAITING];

    public const BADGES = [self::NEW => 'b-blue', self::IN_PROGRESS => 'b-amb', self::WAITING => 'b-gry', self::DONE => 'b-grn', self::REJECTED => 'b-red'];

    public const PRIORITIES = ['low', 'normal', 'high'];

    protected $fillable = [
        'holding_id', 'number', 'type', 'status', 'priority', 'branch_id', 'warehouse_id', 'asset_id', 'consumable_id', 'product_id', 'quantity',
        'description', 'source', 'contact_name', 'contact_phone', 'opened_by', 'assignee_id', 'service_request_id', 'closed_at',
    ];

    protected $attributes = ['status' => self::NEW, 'priority' => 'normal', 'source' => 'web'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'closed_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The warehouse serving the branch when the ticket was opened. */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function consumable(): BelongsTo
    {
        return $this->belongsTo(Consumable::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** Branch staff and regional managers see tickets of their branches only. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (Visibility::limited($user)) {
            $query->whereIn('branch_id', Visibility::branchIds($user));
        }
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN);
    }

    public function code(): string
    {
        return sprintf('TK-%06d', $this->number);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** What the ticket is about, in one line. */
    public function subject(): string
    {
        return match ($this->type) {
            self::DEVICE => $this->asset ? $this->asset->product->name.' · '.($this->asset->serial ?? $this->asset->inventory_number) : '—',
            self::CONSUMABLES => $this->consumable
                ? $this->consumable->name.($this->quantity ? ' × '.((float) $this->quantity) : '')
                : ($this->asset ? __('For device :id', ['id' => $this->asset->inventory_number]) : '—'),
            self::EQUIPMENT => ($this->product?->name ?? '—').' × '.((float) $this->quantity),
            default => '—',
        };
    }
}

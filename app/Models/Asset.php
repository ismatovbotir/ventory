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
 * One physical unit (device) with a serial number. Its status and place
 * change only through App\Services\StockService, which logs every change
 * in asset_movements.
 */
class Asset extends Model
{
    use BelongsToTenant, HasUlids;

    /** In a warehouse, ready to issue. */
    public const IN_WH = 'in_wh';

    /** In a warehouse, needs repair. */
    public const FAULTY = 'faulty';

    /** At a branch. */
    public const INSTALLED = 'installed';

    /** At a service center (module 05). */
    public const IN_SERVICE = 'in_service';

    /** Left stock for good: broken beyond repair, lost or stolen. */
    public const WRITTEN_OFF = 'written_off';

    /** Sent back to the supplier (warranty, wrong delivery). */
    public const RETURNED = 'returned';

    /** A spare part fitted in a device (parent_id = the device); changed only by replacements. */
    public const FITTED = 'fitted';

    public const STATUSES = [self::IN_WH, self::FAULTY, self::INSTALLED, self::FITTED, self::IN_SERVICE, self::WRITTEN_OFF, self::RETURNED];

    /** Statuses of a unit that has a place (a warehouse or a branch). */
    public const PLACED = [self::IN_WH, self::FAULTY, self::INSTALLED];

    /** Badge colour per status (design system classes). */
    public const BADGES = [
        self::IN_WH => 'b-blue', self::FAULTY => 'b-amb', self::INSTALLED => 'b-grn',
        self::FITTED => 'b-grn', self::IN_SERVICE => 'b-acc', self::WRITTEN_OFF => 'b-gry', self::RETURNED => 'b-gry',
    ];

    protected $fillable = [
        'holding_id', 'receipt_id', 'product_id', 'serial', 'inventory_number', 'erp_number', 'status', 'warehouse_id', 'branch_id',
        'area_id', 'spot_id', 'employee_id', 'installed_at', 'in_use_from', 'verified_at',
        'purchase_date', 'purchase_price', 'warranty_until', 'supplier', 'supplier_inn', 'invoice_number', 'parent_id', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date', 'warranty_until' => 'date', 'purchase_price' => 'decimal:2',
            'installed_at' => 'date', 'in_use_from' => 'date', 'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Put into use = the first install, unless a date is already there (typed on the device page).
        static::saving(function (Asset $asset) {
            if ($asset->installed_at && ! $asset->in_use_from) {
                $asset->in_use_from = $asset->installed_at;
            }
        });
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StockReceipt::class, 'receipt_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function spot(): BelongsTo
    {
        return $this->belongsTo(Spot::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** Responsible person at the branch (named in a service center's reports too, so not limited to the own company). */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id')->withoutGlobalScope('tenant');
    }

    /** The handover that waits for a badge and reserves this unit. */
    public function reservedBy(): ?Handover
    {
        return Handover::where('status', Handover::WAITING)->whereHas('items', fn ($q) => $q->where('asset_id', $this->id))->first();
    }

    /** Last on-site check, or the install date when never checked. */
    public function lastSeen(): ?\DateTimeInterface
    {
        return $this->verified_at ?? $this->installed_at;
    }

    public function maintenanceReports(): HasMany
    {
        return $this->hasMany(MaintenanceReport::class)->latest('created_at');
    }

    public function counterReadings(): HasMany
    {
        return $this->hasMany(CounterReading::class)->latest('created_at');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(AssetMovement::class)->latest('created_at')->latest('id');
    }

    /** Units the user may see: limited users only those at their branches / warehouses (App\Support\Visibility). */
    /** Find by serial or inventory number (a device may have no serial). */
    public function scopeIdentifiedBy(Builder $query, string $code): void
    {
        $query->where(fn ($q) => $q->where('serial', mb_strtoupper(trim($code)))->orWhere('inventory_number', trim($code))
            ->orWhere('erp_number', trim($code))->orWhere('assets.id', strtolower(trim($code))));
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (Visibility::limited($user)) {
            $branches = Visibility::branchIds($user);
            $warehouses = Visibility::warehouseIds($user);
            $query->where(fn ($q) => $q->whereIn('branch_id', $branches)->orWhereIn('warehouse_id', $warehouses));
        }
    }

    /** Installed units not checked on site for this many days (or never). */
    public function scopeUnverifiedFor(Builder $query, int $days): void
    {
        $query->where('status', self::INSTALLED)->where(fn ($q) => $q
            ->whereNull('verified_at')->where('installed_at', '<=', today()->subDays($days))
            ->orWhere('verified_at', '<=', now()->subDays($days)));
    }

    /** Units registered at a location (warehouse or branch). */
    public function scopeAt(Builder $query, string $locationId): void
    {
        $query->whereIn('status', self::PLACED)->where(fn ($q) => $q->where('warehouse_id', $locationId)->orWhere('branch_id', $locationId));
    }

    public function isAt(string $locationId): bool
    {
        return in_array($this->status, self::PLACED, true) && in_array($locationId, [$this->warehouse_id, $this->branch_id], true);
    }

    /** Units counted as stock: in a warehouse (working or faulty). */
    public function scopeInStock(Builder $query): void
    {
        $query->whereIn('status', [self::IN_WH, self::FAULTY]);
    }

    public function statusLabel(): string
    {
        return __('status.'.$this->status);
    }

    /** Where the unit is now, for lists. */
    /** The device a spare part is fitted in. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'parent_id');
    }

    /** Spare parts fitted in this device. */
    public function fittedParts(): HasMany
    {
        return $this->hasMany(Asset::class, 'parent_id')->where('status', self::FITTED);
    }

    /** Branch, area (unless it is the main one) and spot; or the warehouse; or the device a part is fitted in. */
    public function placeName(): string
    {
        if ($this->status === self::FITTED && $this->parent) {
            return __('In device :code', ['code' => $this->parent->serial ?? $this->parent->inventory_number]);
        }

        return $this->warehouse?->name
            ?? (collect([$this->branch?->name, $this->area?->is_main ? null : $this->area?->name, $this->spot?->name])->filter()->implode(' · ') ?: '—');
    }
}

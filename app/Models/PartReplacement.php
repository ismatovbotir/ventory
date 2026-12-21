<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** A part replaced in a device (immutable). holding_id = the device's company; performer_holding_id = a service center. */
class PartReplacement extends Model
{
    use BelongsToTenant, HasUlids;

    public const REASONS = ['wear', 'failure', 'test', 'upgrade'];

    /** The removed part goes to a warehouse as faulty, or is written off. */
    public const FAULTY = 'faulty';

    public const SCRAPPED = 'scrapped';

    public const UPDATED_AT = null;

    protected $fillable = ['holding_id', 'asset_id', 'part_product_id', 'part_name', 'part_number', 'new_part_id', 'new_serial', 'old_serial', 'old_part_id',
        'removed', 'reason', 'performer_holding_id', 'service_request_id', 'maintenance_report_id', 'cost', 'warranty_months', 'warranty_until', 'replaced_at', 'user_id'];

    protected function casts(): array
    {
        return ['cost' => 'decimal:2', 'warranty_until' => 'date', 'replaced_at' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Replacements are immutable.'));
        static::deleting(fn () => throw new LogicException('Replacements are immutable.'));
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'part_product_id');
    }

    public function newPart(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'new_part_id');
    }

    public function oldPart(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'old_part_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'performer_holding_id');
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(MaintenanceReport::class, 'maintenance_report_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Warranty ends within $days (and has not ended yet). */
    public function warrantyEndsSoon(int $days = 30): bool
    {
        return $this->warranty_until !== null && ! $this->warranty_until->isPast() && $this->warranty_until->lte(today()->addDays($days));
    }
}

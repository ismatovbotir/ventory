<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One service for one model of the client, with the center's price per device each time it is done. */
class ServiceAgreementLine extends Model
{
    use HasUlids;

    public const MAINTENANCE = 'maintenance';

    public const REPAIR = 'repair';

    public $timestamps = false;

    protected $fillable = ['product_id', 'model', 'quantity', 'service', 'maintenance_template_id', 'offered', 'price'];

    protected function casts(): array
    {
        return ['offered' => 'boolean', 'price' => 'decimal:2', 'quantity' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MaintenanceTemplate::class, 'maintenance_template_id')->withoutGlobalScope('tenant');
    }

    public function serviceLabel(): string
    {
        return $this->service === self::REPAIR ? __('Repair') : ($this->template?->label() ?? '—');
    }

    /** The key of this line in the request form. */
    public function key(): string
    {
        return $this->product_id.'|'.($this->service === self::REPAIR ? self::REPAIR : $this->maintenance_template_id);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Result of one maintenance test. Immutable: it keeps a snapshot of the template used. */
class MaintenanceReport extends Model
{
    use BelongsToTenant, HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['holding_id', 'asset_id', 'maintenance_template_id', 'template', 'passed', 'counter_value', 'branch_id',
        'branch_responsible', 'user_id', 'performer_name', 'performer_holding_id', 'comment'];

    protected function casts(): array
    {
        return ['template' => 'array', 'passed' => 'boolean', 'counter_value' => 'float'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Maintenance reports cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Maintenance reports cannot be deleted.'));
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function templateModel(): BelongsTo
    {
        return $this->belongsTo(MaintenanceTemplate::class, 'maintenance_template_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The service center that ran the test; null = the company's own staff. */
    public function performerHolding(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'performer_holding_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(MaintenanceResult::class)->orderBy('position');
    }

    /** Template name (snapshot) in the current language. */
    public function title(): string
    {
        return MaintenanceResult::pick($this->template['name'] ?? []);
    }
}

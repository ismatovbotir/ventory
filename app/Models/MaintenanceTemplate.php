<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Maintenance test template: what to check on which equipment and how often.
 *
 * - Global (holding_id null): made by the super admin, offered to every company.
 * - A company's own: made from scratch or cloned from a global one (source_id).
 *
 * Companies see global templates and their own; they can never change a global one.
 */
class MaintenanceTemplate extends Model
{
    use HasTranslatedName, HasUlids;

    protected $fillable = ['holding_id', 'source_id', 'uz', 'ru', 'en', 'interval_days', 'counter_every', 'counter_unit', 'reference', 'is_active', 'user_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'counter_every' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if ($tenant = Tenant::id()) {
                $query->where(fn ($q) => $q->whereNull($query->qualifyColumn('holding_id'))->orWhere($query->qualifyColumn('holding_id'), $tenant));
            }
        });

        static::saving(function (self $template) {
            $tenant = Tenant::id();
            if ($tenant && $template->holding_id !== $tenant) {
                throw new LogicException('A company can only save its own maintenance templates.');
            }
        });

        static::deleting(function (self $template) {
            if (Tenant::id() && $template->holding_id !== Tenant::id()) {
                throw new LogicException('A company cannot delete a global template.');
            }
        });
    }

    public function isGlobal(): bool
    {
        return $this->holding_id === null;
    }

    public function steps(): HasMany
    {
        return $this->hasMany(MaintenanceStep::class)->orderBy('position');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'maintenance_template_category');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'maintenance_template_product');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    /** Companies that switched this global template off. */
    public function disabledBy(): BelongsToMany
    {
        return $this->belongsToMany(Holding::class, 'maintenance_template_disabled');
    }

    public function counterStep(): ?MaintenanceStep
    {
        return $this->steps->firstWhere('is_counter', true);
    }

    /** "every 7 days · every 25 km" */
    public function intervalLabel(): string
    {
        return collect([
            $this->interval_days ? __('every :n days', ['n' => $this->interval_days]) : null,
            $this->counter_every ? __('every :n :unit', ['n' => rtrim(rtrim((string) $this->counter_every, '0'), '.'), 'unit' => $this->counter_unit]) : null,
        ])->filter()->implode(' · ') ?: '—';
    }
}

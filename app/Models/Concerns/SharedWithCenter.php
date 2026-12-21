<?php

namespace App\Models\Concerns;

use App\Models\Holding;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For rows shared by two companies: the chain (holding_id) and the service
 * center it works with (center_holding_id). Both see the row, nobody else
 * (other companies get 404). Saving is allowed only for one of the two.
 */
trait SharedWithCenter
{
    public static function bootSharedWithCenter(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if ($tenant = Tenant::id()) {
                $model = $query->getModel();
                $query->where(fn ($q) => $q->where($model->qualifyColumn('holding_id'), $tenant)->orWhere($model->qualifyColumn('center_holding_id'), $tenant));
            }
        });

        static::saving(function ($model) {
            $tenant = Tenant::id();
            $model->holding_id ??= $tenant;
            if ($tenant && $model->holding_id !== $tenant && $model->center_holding_id !== $tenant) {
                throw new LogicException('Only the chain or its service center can save this record.');
            }
        });
    }

    public function holding(): BelongsTo
    {
        return $this->belongsTo(Holding::class);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'center_holding_id');
    }

    /** The signed-in company is the chain (not the center). */
    public function isChain(?string $holdingId): bool
    {
        return $holdingId !== null && $this->holding_id === $holdingId;
    }

    public function isCenter(?string $holdingId): bool
    {
        return $holdingId !== null && $this->center_holding_id === $holdingId;
    }
}

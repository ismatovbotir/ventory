<?php

namespace App\Models\Concerns;

use App\Models\Holding;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For every model owned by a company (`holding_id` column).
 *
 * - Queries only see rows of the signed-in user's company, so records of
 *   another company are "not found" (route model binding answers 404).
 * - New rows get the user's company automatically.
 * - Saving a row into another company throws.
 *
 * The super admin, the console and queued jobs are not scoped: they must
 * filter by holding_id themselves. Use withoutGlobalScope('tenant') only
 * where crossing companies is intended.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if ($tenant = Tenant::id()) {
                $query->where($query->getModel()->qualifyColumn('holding_id'), $tenant);
            }
        });

        // "saving" runs before "creating": fill in the company, then check it.
        static::saving(function ($model) {
            $tenant = Tenant::id();
            $model->holding_id ??= $tenant;

            if ($tenant && $model->holding_id !== $tenant) {
                throw new LogicException('A record can only be saved into the signed-in user\'s company.');
            }
        });
    }

    public function holding(): BelongsTo
    {
        return $this->belongsTo(Holding::class);
    }
}

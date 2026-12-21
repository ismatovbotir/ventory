<?php

namespace App\Models;

use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Location
{
    public const TYPE = self::WAREHOUSE;

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Warehouses the user may see (App\Support\Visibility). */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (($ids = Visibility::warehouseIds($user)) !== null) {
            $query->whereIn('id', $ids);
        }
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }
}

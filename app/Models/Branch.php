<?php

namespace App\Models;

use App\Support\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A branch of a company (store, office, service point) in a region and city. */
class Branch extends Location
{
    public const TYPE = self::BRANCH;

    protected static function booted(): void
    {
        parent::booted();
        // Every branch has a serving warehouse; the central one by default.
        static::creating(function (Branch $branch) {
            $holding = $branch->holding_id ?? auth()->user()?->holding_id;
            $branch->warehouse_id ??= $holding ? self::centralFor($holding)?->id : null;
        });
    }

    /** The warehouse that serves this branch (set on the branch). */
    public function servingWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /** The serving warehouse, else the company's central warehouse. */
    public function servedBy(): ?Warehouse
    {
        return ($this->warehouse_id ? Warehouse::withoutGlobalScope('tenant')->find($this->warehouse_id) : null) ?? self::centralFor($this->holding_id);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class)->orderByDesc('is_main')->orderBy('name');
    }

    public function mainArea(): HasOne
    {
        return $this->hasOne(Area::class)->where('is_main', true);
    }

    /** The branch's responsible person is the one of its main area. */
    public function getResponsibleAttribute(): ?Employee
    {
        return $this->mainArea?->responsible;
    }

    public function spots(): HasMany
    {
        return $this->hasMany(Spot::class)->orderBy('name');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** Branches the user may see (App\Support\Visibility). */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (($ids = Visibility::branchIds($user)) !== null) {
            $query->whereIn('id', $ids);
        }
    }

    /** Branch staff who work here (they see only their branches). */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}

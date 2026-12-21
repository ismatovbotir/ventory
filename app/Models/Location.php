<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's place: a warehouse or a branch (one `locations` table). Use the
 * typed models App\Models\Warehouse and App\Models\Branch; this one is for the
 * Locations page, which lists both.
 */
class Location extends Model
{
    use BelongsToTenant, HasUlids;

    public const WAREHOUSE = 'warehouse';

    public const BRANCH = 'branch';

    public const TYPES = [self::WAREHOUSE, self::BRANCH];

    /** Set by the typed subclasses. */
    public const TYPE = null;

    protected $table = 'locations';

    protected $fillable = ['holding_id', 'type', 'name', 'region_id', 'city_id', 'district', 'address', 'map_url', 'location', 'user_id',
        'area', 'is_central', 'branch_id', 'warehouse_id'];

    protected function casts(): array
    {
        return ['location' => 'array', 'area' => 'decimal:2', 'is_central' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Every branch has a main area (the sales floor and main activities); more are added on Locations.
        static::created(function (Location $location): void {
            if ($location->type === self::BRANCH) {
                Area::create(['holding_id' => $location->holding_id, 'branch_id' => $location->id, 'name' => __('Main area'), 'is_main' => true]);
            }
        });

        if (static::TYPE) {
            static::addGlobalScope('type', fn (Builder $q) => $q->where($q->qualifyColumn('type'), static::TYPE));
            // No return value: a non-null one would stop the other "creating" listeners.
            static::creating(function (Location $location): void {
                $location->type = static::TYPE;
            });
        }
    }

    public function isWarehouse(): bool
    {
        return $this->type === self::WAREHOUSE;
    }

    /** The company's central warehouse (created on approval; the default serving warehouse). */
    public static function centralFor(string $holdingId): ?Warehouse
    {
        return Warehouse::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->where('is_central', true)->first();
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** Responsible person of a warehouse: a user, because its tickets go to them. (Branches: Branch::responsible().) */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

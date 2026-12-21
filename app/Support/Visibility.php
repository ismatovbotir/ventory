<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;

/**
 * What part of the company a user may see (inside the tenant scope):
 * - branch staff: only their branches (and warehouses at those branches);
 * - regional managers: only branches and warehouses in their regions;
 * - everyone else: the whole company (null = no limit).
 */
class Visibility
{
    /** @return string[]|null branch ids, or null for all */
    public static function branchIds(User $user): ?array
    {
        return match ($user->role?->key) {
            Role::BRANCH => $user->branches()->pluck('locations.id')->all(),
            Role::REGIONAL => Branch::whereIn('region_id', self::regionIds($user))->pluck('id')->all(),
            default => null,
        };
    }

    /** @return string[]|null warehouse ids, or null for all */
    public static function warehouseIds(User $user): ?array
    {
        return match ($user->role?->key) {
            Role::BRANCH => Warehouse::whereIn('branch_id', self::branchIds($user))->pluck('id')->all(),
            Role::REGIONAL => Warehouse::whereIn('region_id', self::regionIds($user))->pluck('id')->all(),
            default => null,
        };
    }

    /** May the user open this warehouse or branch of their company? Asked for every row of a list, so looked up once. */
    public static function reaches(User $user, string $locationId): bool
    {
        return ! self::limited($user)
            || in_array($locationId, once(fn () => [...self::branchIds($user), ...self::warehouseIds($user)]), true);
    }

    /** @return int[] regions of a regional manager */
    public static function regionIds(User $user): array
    {
        return $user->regions()->pluck('regions.id')->all();
    }

    public static function limited(User $user): bool
    {
        return $user->hasRole(Role::BRANCH, Role::REGIONAL);
    }
}

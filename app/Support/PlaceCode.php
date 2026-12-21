<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Spot;
use App\Models\User;

/**
 * QR codes of areas and spots hold only their ULID (upper case: a smaller QR). They say where something is
 * and are not secret, unlike an employee's badge code, so scanning one never confirms anything.
 */
class PlaceCode
{
    public static function of(Area|Spot $place): string
    {
        return strtoupper($place->id);
    }

    /** The area or spot of a scanned code, in a branch the user may see. */
    public static function find(string $code, User $user): Area|Spot|null
    {
        $id = strtolower(trim($code));
        if (! preg_match('/^[0-9a-z]{26}$/', $id)) {
            return null;
        }
        $place = Area::where('holding_id', $user->holding_id)->find($id) ?? Spot::where('holding_id', $user->holding_id)->find($id);

        return $place && Branch::visibleTo($user)->whereKey($place->branch_id)->exists() ? $place : null;
    }

    /** The value of the "Area or spot" selects, see Area::split(). */
    public static function value(Area|Spot $place): string
    {
        return ($place instanceof Area ? 'a:' : 's:').$place->id;
    }
}

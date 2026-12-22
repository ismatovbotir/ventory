<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Location;
use App\Models\Spot;
use App\Models\User;

/**
 * QR codes of locations (warehouses, branches), areas and spots. A code is the link to the place's page
 * (/p/{ULID}: what is there and who is responsible, for signed-in users of the company who may see it).
 * Scanners also take the bare ULID of older labels. Codes are not secret, unlike an employee's badge,
 * so scanning one never confirms anything.
 */
class PlaceCode
{
    /** What the QR holds: the link to the place's page. */
    public static function of(Area|Spot|Location $place): string
    {
        return route('places.show', strtoupper($place->id));
    }

    /** The ULID in a scanned code: the link, or the bare ULID; null when it is neither. */
    public static function id(string $code): ?string
    {
        $code = trim($code);
        if (preg_match('~/p/([0-9A-Za-z]{26})/?(?:[?#].*)?$~', $code, $m)) {
            $code = $m[1];
        }
        $id = strtolower($code);

        return preg_match('/^[0-9a-z]{26}$/', $id) ? $id : null;
    }

    /** The area or spot of a scanned code, in a branch the user may see. */
    public static function find(string $code, User $user): Area|Spot|null
    {
        if (! $id = self::id($code)) {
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

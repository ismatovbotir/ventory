<?php

namespace App\Support;

use App\Models\City;
use App\Models\Region;

/**
 * The address of a company or location is not typed: it is put together from the
 * country, region, city and district ("Oʻzbekiston, Toshkent shahri, Toshkent, Chilonzor").
 * It is saved in the language of whoever saves the form.
 */
class Address
{
    public static function compose(int|string|null $regionId, int|string|null $cityId = null, ?string $district = null): ?string
    {
        $region = $regionId ? Region::with('country')->find($regionId) : null;
        $city = $cityId ? City::find($cityId) : null;

        return collect([$region?->country?->label(), $region?->label(), $city?->label(), trim((string) $district)])->filter()->implode(', ') ?: null;
    }
}

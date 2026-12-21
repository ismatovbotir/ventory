<?php

namespace App\Support;

/**
 * Yandex Maps links for companies, warehouses and branches. Any yandex.<tld>
 * maps link is accepted, short ones (yandex.uz/maps/-/CDx…) included. A link
 * with a point (pt=lng,lat, or ll=lng,lat) also gives the coordinates.
 */
class MapLink
{
    /** Validation rules for the map_url field. */
    public static function rules(): array
    {
        return ['nullable', 'string', 'max:500', 'url:https,http', function ($attribute, $value, $fail) {
            if (! self::valid($value)) {
                $fail(__('Paste a Yandex Maps link (yandex.uz/maps/…).'));
            }
        }];
    }

    public static function valid(?string $url): bool
    {
        $parts = parse_url(trim((string) $url));
        $host = strtolower($parts['host'] ?? '');

        return (bool) preg_match('/(^|\.)yandex\.[a-z]{2,3}$/', $host) && str_starts_with($parts['path'] ?? '', '/maps');
    }

    /** ['lat' => .., 'lng' => ..] from the link, or null. */
    public static function coordinates(?string $url): ?array
    {
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
        foreach (['pt', 'll'] as $key) {
            if (is_string($query[$key] ?? null) && preg_match('/^(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $query[$key], $m)) {
                [$lng, $lat] = [(float) $m[1], (float) $m[2]];
                if (abs($lat) <= 90 && abs($lng) <= 180) {
                    return ['lat' => $lat, 'lng' => $lng];
                }
            }
        }

        return null;
    }

    /** Fields to save: the link and the coordinates read from it. */
    public static function fields(?string $url): array
    {
        $url = filled($url) ? trim($url) : null;

        return ['map_url' => $url, 'location' => self::coordinates($url)];
    }
}

<?php

namespace App\Services;

use App\Models\Asset;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Device labels: each device gets a random QR token the first time a label is printed. The QR opens
 * the public device page (/d/{token}); renew() gives a new token, so old labels stop working.
 */
class LabelService
{
    /** Give every device without a token one. */
    public function tokens(Collection $assets): Collection
    {
        foreach ($assets->whereNull('label_token') as $asset) {
            $asset->forceFill(['label_token' => self::newToken()])->saveQuietly();
        }

        return $assets;
    }

    public function renew(Asset $asset): void
    {
        $asset->forceFill(['label_token' => self::newToken()])->saveQuietly();
    }

    public static function url(Asset $asset): string
    {
        return route('device.public', $asset->label_token);
    }

    private static function newToken(): string
    {
        return Str::lower(Str::random(20));
    }
}

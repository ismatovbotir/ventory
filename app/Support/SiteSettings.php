<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Contact details shown on the public site (Contacts page, footer). The super admin edits them on
 * /admin/site; they are stored in site_settings and cached.
 */
class SiteSettings
{
    public const KEYS = ['phone', 'email', 'telegram', 'address', 'hours'];

    private const CACHE = 'site.settings';

    /** @return array<string, ?string> every key, null when not set */
    public static function all(): array
    {
        $saved = Cache::rememberForever(self::CACHE, fn () => DB::table('site_settings')->pluck('value', 'key')->all());

        return array_merge(array_fill_keys(self::KEYS, null), array_intersect_key($saved, array_flip(self::KEYS)));
    }

    public static function get(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    public static function save(array $values): void
    {
        foreach (self::KEYS as $key) {
            $value = trim((string) ($values[$key] ?? ''));
            DB::table('site_settings')->updateOrInsert(['key' => $key], ['value' => $value === '' ? null : $value]);
        }
        Cache::forget(self::CACHE);
    }

    /** A t.me link from "@name", "name" or a full link; null when it is not a Telegram address. */
    public static function telegramUrl(): ?string
    {
        $value = (string) self::get('telegram');
        if (preg_match('~^(?:https?://)?t\.me/([A-Za-z0-9_+]{3,64})/?$~', $value, $m) || preg_match('~^@?([A-Za-z0-9_]{3,64})$~', $value, $m)) {
            return 'https://t.me/'.$m[1];
        }

        return null;
    }
}

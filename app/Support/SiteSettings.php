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

    /** SEO settings (/admin/seo, read by App\Support\Seo): home page title and description per language, robots, verification codes, share image. */
    public const SEO = ['seo_title_uz', 'seo_title_ru', 'seo_title_en', 'seo_description_uz', 'seo_description_ru', 'seo_description_en',
        'seo_index', 'seo_ai', 'seo_google', 'seo_yandex', 'seo_image'];

    private const CACHE = 'site.settings';

    /** @return array<string, ?string> every key, null when not set */
    public static function all(): array
    {
        $saved = Cache::rememberForever(self::CACHE, fn () => DB::table('site_settings')->pluck('value', 'key')->all());

        return array_merge(array_fill_keys(self::KEYS, null), array_intersect_key($saved, array_flip(self::KEYS)));
    }

    /** @return array<string, ?string> the SEO settings, null when not set */
    public static function seo(): array
    {
        self::all(); // fills the cache
        $saved = Cache::get(self::CACHE, []);

        return array_merge(array_fill_keys(self::SEO, null), array_intersect_key($saved, array_flip(self::SEO)));
    }

    public static function get(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    public static function save(array $values, array $keys = self::KEYS): void
    {
        foreach (array_intersect($keys, array_keys($values)) as $key) {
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

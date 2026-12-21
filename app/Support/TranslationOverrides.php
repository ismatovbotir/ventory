<?php

namespace App\Support;

use App\Http\Middleware\SetLocale;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Interface texts the super admin edited on /admin/translations. They are
 * read on top of lang/{locale}.json (see TranslationLoader), cached until the
 * next change.
 */
class TranslationOverrides
{
    private const CACHE = 'translation-overrides';

    /** @return array<string, string> key => text for one language */
    public static function for(string $locale): array
    {
        return self::all()[$locale] ?? [];
    }

    /** @return array<string, array<string, string>> locale => key => text */
    public static function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, function () {
                if (! Schema::hasTable('translations')) {
                    return [];
                }
                $all = [];
                foreach (Translation::all(['locale', 'key', 'value']) as $row) {
                    $all[$row->locale][$row->key] = $row->value;
                }

                return $all;
            });
        } catch (Throwable) {
            return []; // no database yet (fresh install, some console commands)
        }
    }

    /** The texts from lang/{locale}.json, without the overrides. */
    public static function file(string $locale): array
    {
        $path = lang_path($locale.'.json');

        return is_file($path) ? json_decode(file_get_contents($path), true) : [];
    }

    /**
     * Save one key in every language. A text equal to the file's is not stored
     * (the file is the default); an empty one goes back to the file.
     *
     * @param  array<string, ?string>  $values  locale => text
     */
    public static function save(string $key, array $values, User $by): void
    {
        foreach (SetLocale::LOCALES as $locale) {
            $value = trim((string) ($values[$locale] ?? ''));
            $where = ['locale' => $locale, 'key_hash' => sha1($key)];
            if ($value === '' || $value === (self::file($locale)[$key] ?? null)) {
                Translation::where($where)->delete();
            } else {
                Translation::updateOrCreate($where, ['key' => $key, 'value' => $value, 'user_id' => $by->id]);
            }
        }
        self::flush();
    }

    /** Go back to the files' texts for one key. */
    public static function reset(string $key): void
    {
        Translation::where('key_hash', sha1($key))->delete();
        self::flush();
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE);
        app('translator')->setLoaded([]);
    }

    /** Placeholders such as :count or :name in a text. */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:([a-zA-Z_]+)/', $text, $m);
        $names = array_unique($m[1]);
        sort($names);

        return $names;
    }
}

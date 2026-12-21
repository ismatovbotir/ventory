<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use Tests\TestCase;

class LanguagesTest extends TestCase
{
    public function test_every_language_has_every_key(): void
    {
        $base = array_keys(json_decode(file_get_contents(lang_path('ru.json')), true));
        sort($base);

        foreach (SetLocale::LOCALES as $locale) {
            $file = lang_path($locale.'.json');
            $this->assertFileExists($file);

            $keys = array_keys(json_decode(file_get_contents($file), true));
            sort($keys);

            $this->assertSame($base, $keys, "lang/{$locale}.json is missing or has extra keys");
        }
    }

    public function test_switcher_shows_only_visible_languages(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        foreach (['/locale/uz', '/locale/en', '/locale/ru'] as $link) {
            $this->assertStringContainsString($link, $html);
        }
        $this->assertStringNotContainsString('/locale/kk', $html);
        $this->assertStringNotContainsString('/locale/tg', $html);
    }

    public function test_hidden_languages_still_work_by_url(): void
    {
        $this->get('/locale/kk');
        $this->get('/login')->assertSee('Құпиясөз');

        $this->get('/locale/tg');
        $this->get('/login')->assertSee('Парол');

        $this->get('/locale/de')->assertNotFound();
    }
}

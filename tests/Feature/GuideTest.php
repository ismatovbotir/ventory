<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Models\Holding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_language_has_the_same_guide_sections(): void
    {
        $base = require lang_path('en/guide.php');

        foreach (SetLocale::LOCALES as $locale) {
            $guide = require lang_path("{$locale}/guide.php");

            $this->assertNotEmpty($guide['title']);
            $this->assertSame(array_keys($base['sections']), array_keys($guide['sections']), "lang/{$locale}/guide.php sections differ");

            foreach ($base['sections'] as $id => $section) {
                $this->assertCount(count($section['steps']), $guide['sections'][$id]['steps'], "lang/{$locale}/guide.php: {$id} has a different number of steps");
                $this->assertSame($section['tip'] === null, $guide['sections'][$id]['tip'] === null, "lang/{$locale}/guide.php: {$id} tip");
            }
        }
    }

    public function test_owner_opens_guide_even_before_approval(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();

        $this->actingAs($owner)->withSession(['locale' => 'ru'])->get('/help')
            ->assertOk()
            ->assertSee('Инструкция для владельца')
            ->assertSee('<b>Пользователи и роли</b>', false);

        $this->get('/company')->assertSee(route('help.index'), false);
    }

    public function test_guide_is_for_owners_only(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/help')->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get('/help')->assertForbidden();
    }

    public function test_hidden_languages_render_too(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->withSession(['locale' => 'kk'])->get('/help')->assertOk()->assertSee('Иесіне арналған нұсқаулық');
        $this->withSession(['locale' => 'tg'])->get('/help')->assertOk()->assertSee('Дастур барои соҳиб');
    }
}

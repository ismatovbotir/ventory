<?php

namespace Tests\Feature;

use App\Models\Translation;
use App\Models\User;
use App\Support\TranslationOverrides;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The super admin edits interface texts in every language; edits override lang/*.json. */
class TranslationsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->superAdmin()->create();
    }

    public function test_super_admin_edits_a_text_in_every_language_and_resets_it(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['locale' => 'en']);

        $this->get('/admin/translations')->assertOk()->assertSee('Model catalog')->assertSee('Модельдер каталогы');
        $this->get('/admin/translations?q=Model+catalog&edit=Model+catalog')->assertOk()->assertSee('id="text-modal"', false)->assertSee('Каталог моделей');

        $files = collect(['uz', 'en', 'ru', 'kk', 'tg'])->mapWithKeys(fn ($l) => [$l => TranslationOverrides::file($l)['Model catalog']]);
        $this->put('/admin/translations', ['key' => 'Model catalog', 'values' => [...$files, 'kk' => 'Модельдер тізімі']])->assertSessionHasNoErrors();

        // Only the changed language is stored; the app uses it at once.
        $this->assertSame(1, Translation::count());
        $this->assertSame('Модельдер тізімі', __('Model catalog', [], 'kk'));
        $this->assertSame('Каталог моделей', __('Model catalog', [], 'ru'));
        $this->get('/admin/translations?show=edited')->assertSee('Модельдер тізімі')->assertDontSee('>Dashboard<', false);

        // Back to the original text.
        $this->delete('/admin/translations?key='.urlencode('Model catalog'))->assertRedirect();
        $this->assertSame(0, Translation::count());
        $this->assertSame($files['kk'], __('Model catalog', [], 'kk'));
    }

    public function test_placeholders_must_stay_and_unknown_keys_are_refused(): void
    {
        $this->actingAs($this->admin());
        $key = ':count items';
        $this->put('/admin/translations', ['key' => $key, 'values' => ['tg' => 'ашё']])->assertSessionHasErrors('values.tg');
        $this->put('/admin/translations', ['key' => $key, 'values' => ['tg' => ':count ашё']])->assertSessionHasNoErrors();
        $this->assertSame('5 ашё', __($key, ['count' => 5], 'tg'));

        $this->put('/admin/translations', ['key' => 'No such text', 'values' => ['tg' => 'x']])->assertNotFound();
        $this->get('/admin/translations?show=untranslated')->assertOk();
    }

    public function test_only_the_super_admin(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->get('/admin/translations')->assertForbidden();
        $this->put('/admin/translations', ['key' => 'Model catalog', 'values' => ['kk' => 'x']])->assertForbidden();
        $this->assertSame(0, Translation::count());
    }
}

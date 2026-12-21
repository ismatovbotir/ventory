<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_language_is_uzbek(): void
    {
        $this->get('/login')->assertOk();
        $this->assertSame('uz', app()->getLocale());
        $this->assertSame('uz', User::factory()->create()->fresh()->locale);
    }

    public function test_user_language_is_used_and_saved_from_the_switcher(): void
    {
        $user = User::factory()->create(['locale' => 'kk']);

        $this->actingAs($user)->get('/home')->assertOk();
        $this->assertSame('kk', app()->getLocale());

        $this->get('/locale/tg')->assertRedirect();
        $this->assertSame('tg', $user->fresh()->locale);
        $this->get('/home')->assertSee('Тоҷикӣ');
        $this->assertSame('tg', app()->getLocale());
    }

    public function test_admin_sets_an_employee_language(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post('/users', [
            'name' => 'Aziz', 'email' => 'aziz@example.com', 'password' => 'secret123',
            'password_confirmation' => 'secret123', 'role' => Role::VIEWER, 'locale' => 'ru',
        ])->assertRedirect('/users');
        $member = User::where('email', 'aziz@example.com')->sole();
        $this->assertSame('ru', $member->locale);

        $this->put("/users/{$member->id}", ['role' => Role::VIEWER, 'locale' => 'tg'])->assertRedirect('/users');
        $this->assertSame('tg', $member->fresh()->locale);
        $this->put("/users/{$member->id}", ['role' => Role::VIEWER, 'locale' => 'fr'])->assertSessionHasErrors('locale');
    }
}

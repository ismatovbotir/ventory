<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesignTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::factory()->create([
            'name' => 'Sardor Nazarov',
            'email' => 'owner@example.com',
        ]);
    }

    public function test_guest_pages_render_in_new_design(): void
    {
        foreach (['/login', '/register', '/password/reset'] as $url) {
            $this->get($url)->assertOk()->assertSee('Ventory')->assertSee('class="auth"', false);
        }
        // The home page is the public site, with its own layout (SiteTest).
        $this->get('/')->assertOk()->assertSee('Ventory')->assertSee('class="site"', false);
    }

    public function test_user_can_log_in_and_see_dashboard(): void
    {
        $this->makeUser();

        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'password'])
            ->assertRedirect('/home');

        $this->withSession(['locale' => 'ru'])->get('/home')
            ->assertOk()
            ->assertSee('class="side"', false)
            ->assertSee('Дашборд')
            ->assertSee('Sardor Nazarov');
    }

    public function test_language_switcher_changes_locale(): void
    {
        $this->actingAs($this->makeUser());

        $this->from('/home')->get('/locale/uz')->assertRedirect('/home');
        $this->get('/home')->assertSee('Boshqaruv paneli');

        $this->get('/locale/de')->assertNotFound();

        $this->get('/locale/en');
        $this->get('/home')->assertSee('Dashboard');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Support\DevLogin;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevLoginTest extends TestCase
{
    use RefreshDatabase;

    private function asEnvironment(string $env): void
    {
        $this->app->detectEnvironment(fn () => $env);
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_local_skips_login_and_shows_switcher(): void
    {
        $this->asEnvironment('local');

        $this->get('/login')->assertRedirect('/home');
        $this->get('/home')->assertOk()->assertSee('DEV')->assertSee('name="persona"', false)
            ->assertSee('value="retail.owner"', false)->assertSee('value="seller.owner"', false)->assertSee('value="super_admin"', false)
            ->assertDontSee('value="service.owner"', false)->assertDontSee('value="retail.staff"', false);
        $this->assertAuthenticated();
        $this->assertSame('owner@ventory.local', auth()->user()->email);
        $this->assertSame(count(config('ventory.roles')), Role::count());
    }

    public function test_switcher_opens_each_panel(): void
    {
        $this->asEnvironment('local');
        $this->get('/home')->assertOk();

        $this->post('/dev/role', ['persona' => 'service.owner'])->assertRedirect('/home');
        $this->assertSame(['supplier'], auth()->user()->holding->types);
        $this->assertTrue(auth()->user()->isOwner());
        $this->withSession(['locale' => 'en'])->get('/home')->assertOk()->assertSee('Repair requests')->assertDontSee('Serial stock');

        $this->post('/dev/role', ['persona' => 'seller.staff']);
        $this->assertSame(['supplier'], auth()->user()->holding->types);
        $this->assertTrue(auth()->user()->hasRole('admin'));
        $this->get('/home')->assertOk()->assertSee('Tenders')->assertSee('Repair requests')->assertSee('Users and roles');

        $this->post('/dev/role', ['persona' => 'retail.staff']);
        $this->assertTrue(auth()->user()->hasRole('warehouse'));
        $this->get('/home')->assertOk()->assertDontSee('Users and roles');

        $this->post('/dev/role', ['persona' => 'super_admin']);
        $this->assertTrue(auth()->user()->isSuperAdmin());
        $this->get('/admin/tenants')->assertOk()->assertSee('TexServis')->assertSee('POS Market');

        // The switcher shows one entry per player; other personas still sign in (TexServis, staff).
        app()->setLocale('en');
        $this->assertSame(['super_admin' => 'Super admin', 'retail.owner' => 'Retail chain · SavdoMart', 'seller.owner' => 'Supplier · POS Market'], DevLogin::players());
        $this->get('/admin/tenants')->assertSee('value="seller.owner"', false)->assertDontSee('value="seller.staff"', false);

        // Unknown personas fall back to the retail owner.
        $this->post('/dev/role', ['persona' => 'hacker']);
        $this->assertSame('owner@ventory.local', auth()->user()->email);
    }

    public function test_can_be_switched_off_in_local(): void
    {
        $this->asEnvironment('local');
        config(['ventory.dev_login' => false]);

        $this->get('/home')->assertRedirect('/login');
        $this->post('/dev/role', ['persona' => 'super_admin'])->assertNotFound();
        $this->assertGuest();
    }

    public function test_never_active_in_production(): void
    {
        $this->asEnvironment('production');

        $this->get('/home')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/dev/role', ['persona' => 'super_admin'])->assertNotFound();
        $this->assertGuest();
        $this->get('/login')->assertDontSee('name="persona"', false);
    }
}

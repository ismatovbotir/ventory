<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\User;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'Test phone',
        ])->assertOk()->json('token');
    }

    public function test_login_returns_token_and_user(): void
    {
        $user = User::factory()->create(['name' => 'Aziz']);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPhone'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role' => ['key', 'name'], 'company' => ['id', 'type', 'types', 'status'], 'can_use_panel']])
            ->assertJsonPath('user.name', 'Aziz')
            ->assertJsonPath('user.role.key', 'owner')
            ->assertJsonPath('user.can_use_panel', true);
    }

    public function test_wrong_password_is_refused(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_api_needs_token_and_answers_json(): void
    {
        $this->get('/api/v1/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_me_and_logout_revoke_only_this_device(): void
    {
        $user = User::factory()->create();
        $phone = $this->login($user);
        $tablet = $this->login($user);

        $this->withToken($phone)->getJson('/api/v1/me')->assertOk()->assertJsonPath('user', null)->assertJsonPath('data.email', $user->email);
        $this->withToken($phone)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertSame(1, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($phone)->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken($tablet)->getJson('/api/v1/me')->assertOk();
    }

    public function test_pending_company_is_flagged(): void
    {
        $user = User::factory()->withCompanyStatus(Holding::PENDING)->create();

        $this->withToken($this->login($user))->getJson('/api/v1/me')
            ->assertJsonPath('data.can_use_panel', false)
            ->assertJsonPath('data.company.status', 'pending');
    }

    public function test_directories_in_requested_language(): void
    {
        $this->seed(DirectorySeeder::class);
        $token = $this->login(User::factory()->create());

        $categories = $this->withToken($token)->withHeader('Accept-Language', 'uz')->getJson('/api/v1/directories/categories')
            ->assertOk()->json('data');
        $register = collect($categories)->firstWhere('name', 'Onlayn kassa');
        $this->assertSame('cash-register', $register['icon']);
        $this->assertStringEndsWith('/icons/inventory/cash-register.svg', $register['icon_url']);
        $this->assertNotNull($register['parent_id']);

        $this->withToken($token)->withHeader('Accept-Language', 'ru-RU,ru;q=0.9')->getJson('/api/v1/directories/countries')
            ->assertOk()->assertJsonFragment(['name' => 'Узбекистан']);

        $region = $this->withToken($token)->getJson('/api/v1/directories/regions')->json('data.0');
        $cities = $this->withToken($token)->getJson('/api/v1/directories/cities?parent='.$region['id'])->json('data');
        $this->assertNotEmpty($cities);
        $this->assertSame([$region['id']], array_values(array_unique(array_column($cities, 'region_id'))));

        $this->withToken($token)->getJson('/api/v1/directories/brands')->assertOk()->assertJsonFragment(['name' => 'Zebra']);
        $this->withToken($token)->getJson('/api/v1/directories/nope')->assertNotFound();
    }
}

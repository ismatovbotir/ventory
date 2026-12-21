<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Services\TicketService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $extra = []): array
    {
        return $extra + [
            'name' => 'Dilnoza Rahimova',
            'email' => 'dilnoza@example.com',
            'phone' => '+998 91 000 00 00',
            'role' => 'warehouse',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ];
    }

    private function branchOf(User $user, string $name = 'Chilonzor'): Branch
    {
        $this->seed(DirectorySeeder::class);

        return Branch::withoutGlobalScope('tenant')->create([
            'holding_id' => $user->holding_id, 'name' => $name, 'region_id' => Region::value('id'),
        ]);
    }

    public function test_owner_adds_member_with_role(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->post('/users', $this->member())->assertRedirect('/users');

        $member = User::where('email', 'dilnoza@example.com')->sole();
        $this->assertSame($owner->holding_id, $member->holding_id);
        $this->assertTrue($member->hasRole('warehouse'));
        $this->get('/users')->assertOk()->assertSee('Dilnoza Rahimova');

        // The new member can sign in and use the panel.
        auth()->logout();
        $this->post('/login', ['email' => 'dilnoza@example.com', 'password' => 'secret123'])->assertRedirect('/home');
        $this->get('/home')->assertOk();
    }

    public function test_nobody_can_be_made_owner_or_super_admin(): void
    {
        $owner = User::factory()->create();

        foreach (['owner', 'super_admin', 'staff'] as $role) {
            $this->actingAs($owner)->post('/users', $this->member(['role' => $role]))->assertSessionHasErrors('role');
        }
        $this->assertDatabaseMissing('users', ['email' => 'dilnoza@example.com']);
    }

    public function test_branch_staff_need_branches_of_own_company(): void
    {
        $owner = User::factory()->create();
        $mine = $this->branchOf($owner);
        $foreign = $this->branchOf(User::factory()->create(), 'Foreign');

        $this->actingAs($owner)->post('/users', $this->member(['role' => 'branch']))->assertSessionHasErrors('branches');
        $this->post('/users', $this->member(['role' => 'branch', 'branches' => [$foreign->id]]))->assertSessionHasErrors('branches.0');

        $this->post('/users', $this->member(['role' => 'branch', 'branches' => [$mine->id]]))->assertRedirect('/users');
        $this->assertSame([$mine->id], User::where('email', 'dilnoza@example.com')->sole()->branches->pluck('id')->all());
    }

    public function test_admin_manages_team_but_not_the_owner(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->role(Role::ADMIN)->create(['holding_id' => $owner->holding_id]);
        $viewer = User::factory()->staff()->create(['holding_id' => $owner->holding_id]);

        $this->actingAs($admin)->get('/users')->assertOk();
        $this->put("/users/{$viewer->id}", ['role' => 'technician'])->assertRedirect('/users');
        $this->assertTrue($viewer->fresh()->hasRole('technician'));

        $this->put("/users/{$owner->id}", ['role' => 'viewer'])->assertForbidden();
        $this->delete("/users/{$owner->id}")->assertForbidden();
        $this->delete("/users/{$admin->id}")->assertForbidden(); // not yourself
        $this->assertTrue($owner->fresh()->isOwner());
    }

    public function test_other_roles_cannot_manage_team(): void
    {
        $owner = User::factory()->create();

        foreach (['warehouse', 'branch', 'technician', 'viewer'] as $role) {
            $user = User::factory()->role($role)->create(['holding_id' => $owner->holding_id]);
            $this->actingAs($user)->get('/users')->assertForbidden();
            $this->post('/users', $this->member())->assertForbidden();
        }
    }

    public function test_team_list_shows_only_own_company(): void
    {
        $owner = User::factory()->create();
        User::factory()->create(['name' => 'Other Company Owner']);

        $this->actingAs($owner)->get('/users')->assertOk()->assertDontSee('Other Company Owner');
    }

    public function test_cannot_touch_users_of_another_company(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->staff()->create();

        $this->actingAs($owner)->delete("/users/{$stranger->id}")->assertNotFound();
        $this->put("/users/{$stranger->id}", ['role' => 'admin'])->assertNotFound();
        $this->delete("/users/{$owner->id}")->assertForbidden();

        $this->assertModelExists($stranger);
        $this->assertTrue($stranger->fresh()->hasRole('viewer'));
    }

    public function test_owner_deactivates_member_who_keeps_their_history(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $owner->holding_id, 'name' => 'Aziz Karimov', 'email' => 'aziz@example.com', 'password' => 'secret123']);
        $branch = $this->branchOf($owner);
        $this->actingAs($member);
        $warehouse = Warehouse::create(['name' => 'Central', 'region_id' => Region::value('id'), 'is_central' => true, 'user_id' => $member->id]);
        $product = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::value('id')]);
        app(StockService::class)->receive($warehouse, $product, ['Z1'], [], $member);
        $tickets = app(TicketService::class);
        $open = $tickets->open(['type' => 'equipment', 'branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 1], $member);
        $tickets->take($open, $member);
        $member->createToken('phone');

        $this->actingAs($owner)->withSession(['locale' => 'en'])->delete("/users/{$member->id}")->assertSessionHasNoErrors()->assertRedirect('/users');
        $this->assertTrue($member->fresh()->isDeactivated());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame($owner->id, $warehouse->fresh()->user_id);
        $this->assertNull($open->fresh()->assignee_id);

        // Still named in the history, marked in the list, not offered as a responsible person.
        $this->get('/movements')->assertOk()->assertSee('Aziz Karimov');
        $this->get("/tickets/{$open->id}")->assertOk()->assertSee('Nobody is responsible: Aziz Karimov was deactivated')->assertDontSee('<option value="'.$member->id.'"', false);
        $this->get('/users')->assertOk()->assertSee('Aziz Karimov')->assertSee('Deactivated')->assertSee(route('users.activate', $member), false);
        $this->get('/locations?add=warehouse')->assertOk()->assertDontSee('<option value="'.$member->id.'"', false);
        $this->post('/locations', ['type' => 'branch', 'name' => 'B', 'region_id' => Region::value('id'), 'employee_id' => $member->employee->id])->assertSessionHasErrors('employee_id');

        // Can't sign in to the panel or the app; a wrong password says nothing about the account.
        auth()->logout();
        $login = ['email' => 'aziz@example.com', 'password' => 'secret123'];
        $message = 'Your account is deactivated. Contact your company administrator.';
        $this->post('/login', $login)->assertSessionHasErrors(['email' => $message]);
        $this->assertGuest();
        $this->post('/login', ['password' => 'wrong'] + $login)->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->postJson('/api/v1/auth/login', $login + ['device_name' => 'phone'], ['Accept-Language' => 'en'])->assertUnprocessable()->assertJsonValidationErrors(['email' => $message]);

        // Activated again: the same role and password.
        $this->actingAs($owner)->post("/users/{$member->id}/activate")->assertRedirect('/users');
        auth()->logout();
        $this->post('/login', $login)->assertRedirect('/home');
        $this->assertAuthenticatedAs($member);
        $this->assertTrue($member->fresh()->hasRole(Role::WAREHOUSE));
    }

    public function test_open_session_of_a_deactivated_user_ends(): void
    {
        $user = User::factory()->staff()->create();
        $this->actingAs($user)->get('/home')->assertOk();

        $user->forceFill(['deactivated_at' => now()])->save();
        $this->get('/home')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($user)->getJson('/home')->assertUnauthorized();
    }

    public function test_only_own_team_can_be_activated(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->staff()->create(['deactivated_at' => now()]);
        $this->actingAs($owner)->post("/users/{$stranger->id}/activate")->assertNotFound();

        $viewer = User::factory()->staff()->create(['holding_id' => $owner->holding_id]);
        $this->actingAs($viewer)->post("/users/{$stranger->id}/activate")->assertForbidden();
        $this->assertTrue($stranger->fresh()->isDeactivated());
    }
}

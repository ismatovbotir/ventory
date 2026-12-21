<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Spot;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\Barcode;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Employees (with and without a login), their badges, and the areas of a branch. */
class EmployeesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create(['name' => 'Owner One']);
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => Region::value('id')]);
    }

    public function test_every_user_is_an_employee_and_follows_the_user(): void
    {
        $this->assertSame('Owner One', $this->owner->employee->name);
        $member = User::factory()->staff()->create(['holding_id' => $this->owner->holding_id, 'name' => 'Aziz']);
        $member->update(['name' => 'Aziz Karimov', 'phone' => '+998901112233']);
        $this->assertSame(['Aziz Karimov', '+998901112233'], [$member->employee->fresh()->name, $member->employee->fresh()->phone]);

        $this->delete("/users/{$member->id}")->assertSessionHasNoErrors();
        $this->assertTrue($member->employee->fresh()->isDeactivated());
        $this->post("/employees/{$member->employee->id}/activate")->assertForbidden(); // done on Users and roles
        $this->post("/users/{$member->id}/activate");
        $this->assertFalse($member->employee->fresh()->isDeactivated());

        User::factory()->superAdmin()->create(); // no company, no employee
        $this->assertSame(2, Employee::count());
    }

    public function test_employees_without_a_login(): void
    {
        $this->post('/employees', ['name' => 'Malika', 'position' => 'Cashier', 'location_id' => $this->branch->id])->assertSessionHasNoErrors()->assertRedirect('/employees');
        $malika = Employee::where('name', 'Malika')->sole();
        $this->assertMatchesRegularExpression('/^[2-9A-Z]{12}$/', $malika->badge_code);
        $this->get('/employees')->assertOk()->assertSee('Malika')->assertSee('Chilonzor')->assertSee('Owner One')
            ->assertSee('form="badges" class="btn" data-needs-pick disabled', false); // until somebody is ticked

        // The company's own card instead of the made code; unique in the company, printable characters only.
        $edit = ['name' => 'Malika K.', 'position' => 'Senior cashier'];
        $this->put("/employees/{$malika->id}", $edit + ['badge_code' => 'card-0042'])->assertSessionHasNoErrors();
        $this->assertSame(['Malika K.', 'CARD-0042'], [$malika->fresh()->name, $malika->fresh()->badge_code]);
        $this->put("/employees/{$malika->id}", $edit + ['badge_code' => ''])->assertSessionHasNoErrors();
        $this->assertSame('CARD-0042', $malika->fresh()->badge_code);
        $this->post('/employees', ['name' => 'X', 'badge_code' => 'CARD-0042'])->assertSessionHasErrors('badge_code');
        $this->post('/employees', ['name' => 'X', 'badge_code' => 'КАРТА-1'])->assertSessionHasErrors('badge_code');

        $this->get('/employees/badges?employees[]='.$malika->id)->assertOk()->assertSee('Malika K.')->assertSee('<svg', false);
        $this->get('/employees/badges')->assertOk()->assertSee('Tick employees');

        // Given a login later: the same person, not a second one.
        $this->get('/users')->assertOk()->assertSee('Malika K., Senior cashier');
        $this->post('/users', ['name' => 'Malika K.', 'email' => 'malika@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'role' => 'viewer', 'employee_id' => $malika->id])->assertSessionHasNoErrors();
        $this->assertSame(User::where('email', 'malika@example.com')->value('id'), $malika->fresh()->user_id);
        $this->assertSame(1, Employee::where('name', 'Malika K.')->count());
        $this->delete("/employees/{$malika->id}")->assertForbidden(); // has a login now
    }

    public function test_only_administrators_see_employees_and_only_their_own(): void
    {
        $holding = ['holding_id' => $this->owner->holding_id];
        $this->actingAs(User::factory()->role(Role::WAREHOUSE)->create($holding))->get('/employees')->assertForbidden();
        $this->get('/employees/badges')->assertForbidden();
        $this->actingAs(User::factory()->role(Role::ADMIN)->create($holding))->get('/employees')->assertOk();

        $mine = $this->owner->employee;
        $main = $this->branch->mainArea;
        $other = User::factory()->create();
        $this->actingAs($other)->get('/employees')->assertOk()->assertDontSee('Owner One');
        $this->put("/employees/{$mine->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->post("/employees/{$mine->id}/badge")->assertNotFound();
        $this->get('/employees/badges?employees[]='.$mine->id)->assertOk()->assertDontSee('Owner One');
        $this->post('/employees', ['name' => 'X', 'location_id' => $this->branch->id])->assertSessionHasErrors('location_id');
        $this->post("/branches/{$this->branch->id}/areas", ['name' => 'X'])->assertNotFound();
        $this->put("/areas/{$main->id}", ['name' => 'X'])->assertNotFound();
    }

    public function test_areas_are_managed_on_locations(): void
    {
        $main = $this->branch->mainArea;
        $this->assertSame(['Main area', true], [$main->name, $main->is_main]);
        $guard = Employee::create(['name' => 'Botir', 'position' => 'Guard']);

        $this->post("/branches/{$this->branch->id}/areas", ['name' => 'Security', 'size' => 18.5, 'employee_id' => $guard->id])
            ->assertRedirect(route('locations.show', $this->branch));
        $this->post("/branches/{$this->branch->id}/areas", ['name' => 'Security'])->assertSessionHasErrorsIn('area', 'name');
        $security = Area::where('name', 'Security')->sole();
        $this->post("/branches/{$this->branch->id}/spots", ['name' => 'Post 1', 'area_id' => $security->id])->assertSessionHasNoErrors();
        $this->post("/branches/{$this->branch->id}/spots", ['name' => 'Lane 1'])->assertSessionHasNoErrors();
        $this->assertSame([$security->id, $main->id], [Spot::where('name', 'Post 1')->value('area_id'), Spot::where('name', 'Lane 1')->value('area_id')]);
        $this->get('/locations/'.$this->branch->id)->assertOk()->assertSee('Security')->assertSee('18.5')->assertSee('Botir, Guard')->assertSee('Post 1');
        $this->put("/areas/{$main->id}", ['name' => 'Sales floor', 'size' => 450])->assertSessionHasNoErrors();
        $this->assertSame('Sales floor', $main->fresh()->name);

        // Devices: placed in an area, counted and filtered by it.
        $wh = Warehouse::create(['name' => 'Central', 'region_id' => Region::value('id')]);
        $stock = app(StockService::class);
        $units = $stock->receive($wh, Product::create(['name' => 'Camera', 'category_id' => Category::value('id')]), ['CAM-ONE', 'CAM-TWO'], [], $this->owner);
        $this->post('/stock/move', ['assets' => [$units[0]->id], 'action' => 'issue', 'branch_id' => $this->branch->id, 'place' => 'a:'.$security->id])->assertSessionHasNoErrors();
        $this->post('/stock/move', ['assets' => [$units[1]->id], 'action' => 'issue', 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $this->assertSame([$security->id, $main->id], [$units[0]->fresh()->area_id, $units[1]->fresh()->area_id]);
        $this->get('/stock?place=br:'.$this->branch->id.'&area='.$security->id)->assertOk()->assertSee('CAM-ONE')->assertDontSee('CAM-TWO');

        // The main area stays; one with spots, devices or history too; an unused one goes.
        $this->delete("/areas/{$main->id}")->assertSessionHas('error');
        $this->delete("/areas/{$security->id}")->assertSessionHas('error');
        $this->post("/branches/{$this->branch->id}/areas", ['name' => 'Finance']);
        $finance = Area::where('name', 'Finance')->sole();
        $this->delete("/areas/{$finance->id}")->assertSessionMissing('error');
        $this->assertModelMissing($finance);

        // Deactivating someone takes them off their areas.
        $this->delete("/employees/{$guard->id}");
        $this->assertNull($security->fresh()->employee_id);

        $keeper = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($keeper)->post("/branches/{$this->branch->id}/areas", ['name' => 'X'])->assertForbidden();
        $this->get('/locations/'.$this->branch->id)->assertOk()->assertDontSee('Add area');
    }

    public function test_barcode_symbols(): void
    {
        // Published Code 128 example: "Wikipedia" in set B has the check symbol 88.
        $this->assertSame([104, 55, 73, 75, 73, 80, 69, 68, 73, 65, 88], Barcode::symbols('Wikipedia'));
        for ($i = 0; $i <= 105; $i++) {
            $this->assertSame(11, array_sum(str_split(Barcode::pattern($i))));
        }
    }
}

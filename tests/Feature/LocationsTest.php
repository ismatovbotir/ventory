<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\City;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $region;

    private Warehouse $central;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $this->region = Region::value('id');
        $this->central = Warehouse::create(['name' => 'Main', 'region_id' => $this->region, 'is_central' => true, 'user_id' => $this->owner->id]);
    }

    public function test_warehouses_and_branches_are_one_list_with_a_type(): void
    {
        $this->post('/locations', ['type' => 'warehouse', 'name' => 'Chilonzor', 'region_id' => $this->region])->assertRedirect('/locations');
        $this->post('/locations', ['type' => 'branch', 'name' => 'Chilonzor', 'region_id' => $this->region])->assertRedirect('/locations'); // same name, other type
        $this->post('/locations', ['type' => 'branch', 'name' => 'Chilonzor', 'region_id' => $this->region])->assertSessionHasErrors('name');
        $this->post('/locations', ['type' => 'kiosk', 'name' => 'X', 'region_id' => $this->region])->assertSessionHasErrors('type');

        // The typed models see only their type.
        $this->assertSame([3, 2, 1], [Location::count(), Warehouse::count(), Branch::count()]);
        $this->assertNull(Branch::find($this->central->id));

        $this->get('/locations')->assertOk()->assertSee('Main')->assertSee('Chilonzor')->assertSee(__('Central'));
        $this->get('/locations?type=branch')->assertOk()->assertSee(route('stock.index', ['place' => 'br:'.Branch::value('id')]), false)
            ->assertDontSee(route('stock.index', ['place' => 'wh:'.$this->central->id]), false);
        $this->get('/locations?warehouse='.$this->central->id)->assertOk()->assertSee(route('stock.index', ['place' => 'br:'.Branch::value('id')]), false);
        $this->get('/warehouses')->assertRedirect('/locations?type=warehouse');
        $this->get('/locations?add=branch')->assertOk()->assertDontSee('id="location-modal" hidden', false);
    }

    public function test_every_branch_has_a_serving_warehouse_central_by_default(): void
    {
        $this->post('/locations', ['type' => 'branch', 'name' => 'A', 'region_id' => $this->region])->assertSessionHasNoErrors();
        $a = Branch::where('name', 'A')->sole();
        $this->assertSame($this->central->id, $a->warehouse_id);
        $this->assertSame($this->central->id, Branch::create(['name' => 'B', 'region_id' => $this->region])->warehouse_id);

        $north = Warehouse::create(['name' => 'North', 'region_id' => $this->region]);
        $edit = ['name' => 'A', 'region_id' => $this->region];
        $this->put('/locations/'.$a->id, $edit + ['warehouse_id' => $north->id])->assertSessionHasNoErrors();
        $this->put('/locations/'.$a->id, $edit)->assertSessionHasNoErrors(); // not sent: kept
        $this->assertSame($north->id, $a->fresh()->warehouse_id);
        $this->put('/locations/'.$a->id, $edit + ['warehouse_id' => ''])->assertSessionHasErrors('warehouse_id');
        $this->put('/locations/'.$a->id, $edit + ['warehouse_id' => $a->id])->assertSessionHasErrors('warehouse_id'); // a branch can't serve

        // The central warehouse and a warehouse that serves branches stay.
        $this->delete('/locations/'.$this->central->id)->assertSessionHas('error');
        $this->delete('/locations/'.$north->id)->assertSessionHas('error');
        $this->assertSame(2, Warehouse::count());
    }

    public function test_other_companies_locations_are_out_of_reach(): void
    {
        $branch = Branch::create(['name' => 'Mine', 'region_id' => $this->region]);
        $this->actingAs(User::factory()->create());

        $this->get('/locations')->assertOk()->assertDontSee('Mine');
        $this->get('/locations?edit='.$branch->id)->assertNotFound();
        $this->put('/locations/'.$branch->id, ['name' => 'X', 'region_id' => $this->region])->assertNotFound();
        $this->delete('/locations/'.$branch->id)->assertNotFound();
        $this->post('/locations', ['type' => 'branch', 'name' => 'Y', 'region_id' => $this->region, 'warehouse_id' => $this->central->id])->assertSessionHasErrors('warehouse_id');
    }

    public function test_menu_sections_and_groups_fold(): void
    {
        $this->get('/receipts')->assertOk()->assertSee('data-fold="Operations" data-current', false)
            ->assertSee('data-fold="Operations/Receipts" data-current', false)->assertSee('data-fold="Setup"', false);
    }

    public function test_region_and_city_follow_the_country(): void
    {
        $city = City::where('region_id', $this->region)->first();
        $other = City::where('region_id', '!=', $this->region)->first();
        $country = Region::find($this->region)->country_id;

        // New: the central warehouse's country, no region yet, so the city is closed.
        $html = $this->get('/locations?add=branch')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$country.'"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/<select id="city_id" name="city_id"\s+disabled/', $html);
        $this->assertStringContainsString('<option value="'.$this->region.'" data-parent="'.$country.'"', $html);
        $this->assertStringContainsString('<option value="'.$city->id.'" data-parent="'.$this->region.'"', $html);

        $branch = ['type' => 'branch', 'name' => 'A', 'region_id' => $this->region];
        $this->post('/locations', ['region_id' => ''] + $branch)->assertSessionHasErrors('region_id');
        $this->post('/locations', $branch + ['city_id' => $other->id])->assertSessionHasErrors('city_id');
        $this->post('/locations', $branch + ['city_id' => $city->id, 'district' => 'Yunusobod'])->assertSessionHasNoErrors();
        $region = Region::with('country')->find($this->region);
        $address = "{$region->country->en}, {$region->en}, {$city->en}, Yunusobod";
        $this->assertSame($address, Branch::sole()->address); // never typed
        $this->get('/locations')->assertSee($address);
        $this->get('/locations?edit='.Branch::value('id'))->assertSee('<input id="address" value="'.$address.'" disabled>', false);

        // Edit: the saved city is open and selected.
        $html = $this->get('/locations?edit='.Branch::value('id'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<select id="city_id" name="city_id"\s+disabled/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$city->id.'" data-parent="'.$this->region.'"\s+selected/', $html);
        $this->get('/company')->assertOk()->assertSee('data-place', false);
    }

    public function test_a_branch_can_have_a_responsible_person(): void
    {
        $person = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id, 'name' => 'Aziz Karimov']);
        $stranger = Employee::withoutGlobalScope('tenant')->where('user_id', User::factory()->create()->id)->sole();
        $branch = ['type' => 'branch', 'name' => 'A', 'region_id' => $this->region];

        $this->get('/locations?add=branch')->assertOk()->assertSee('id="employee_id"', false);
        $this->post('/locations', $branch + ['employee_id' => $stranger->id])->assertSessionHasErrors('employee_id');
        $this->post('/locations', $branch + ['employee_id' => $person->employee->id])->assertSessionHasNoErrors();
        $a = Branch::sole();
        $this->assertSame($person->employee->id, $a->responsible->id);
        $this->assertSame([$person->employee->id, true], [$a->mainArea->employee_id, $a->mainArea->is_main]); // kept on the main area
        $this->get('/locations?type=branch')->assertOk()->assertSeeInOrder(['<tbody>', 'Aziz Karimov', '</tbody>'], false);
        $this->get('/stock?place=br:'.$a->id)->assertOk()->assertSee('Aziz Karimov');

        // Optional for a branch; a warehouse falls back to the owner.
        $this->put('/locations/'.$a->id, ['name' => 'A', 'region_id' => $this->region, 'employee_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->responsible);

        // Deactivating the person: their warehouses go to the owner, their branches have nobody.
        $a->mainArea()->update(['employee_id' => $person->employee->id]);
        $this->central->update(['user_id' => $person->id]);
        $this->delete('/users/'.$person->id)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($person->fresh()->isDeactivated());
        $this->assertSame([null, $this->owner->id], [$a->fresh()->responsible, $this->central->fresh()->user_id]);
    }

    public function test_a_location_has_its_own_page(): void
    {
        $this->seed(DirectorySeeder::class);
        $owner = User::factory()->create();
        $this->actingAs($owner)->withSession(['locale' => 'en']);
        $wh = Warehouse::create(['name' => 'Page warehouse', 'region_id' => Region::value('id'), 'area' => 120]);
        $branch = Branch::create(['name' => 'Page branch', 'region_id' => Region::value('id'), 'warehouse_id' => $wh->id]);

        $this->get('/locations')->assertSee(route('locations.show', $wh), false)->assertSee(route('locations.show', $branch), false);
        $this->get("/locations/{$branch->id}")->assertOk()->assertSee('Areas and spots')->assertSee('Add area')->assertSee(route('locations.show', $wh), false);
        $this->get("/locations/{$wh->id}")->assertOk()->assertSee('120')->assertSee('Page branch')->assertDontSee('Areas and spots');

        // Branch staff open only their branch; another company nothing.
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $owner->holding_id]);
        $other = Branch::create(['name' => 'Other branch', 'region_id' => Region::value('id')]);
        $staff->branches()->attach($branch->id);
        $this->actingAs($staff)->get("/locations/{$branch->id}")->assertOk()->assertDontSee('Add area');
        $this->get("/locations/{$other->id}")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/locations/{$branch->id}")->assertNotFound();
    }
}
